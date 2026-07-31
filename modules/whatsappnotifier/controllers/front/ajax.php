<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/../../classes/ConversationManager.php';
require_once dirname(__FILE__) . '/../../classes/ProviderFactory.php';

class WhatsAppNotifierAjaxModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        header('Content-Type: application/json');

        // Authenticate admin via cookie
        $employee = $this->getAdminEmployee();
        if (!$employee) {
            http_response_code(403);
            die(json_encode(['error' => 'Not authorized']));
        }

        $action  = Tools::getValue('action');
        $idOrder = (int) Tools::getValue('id_order');

        if (!$idOrder) {
            http_response_code(400);
            die(json_encode(['error' => 'Missing order ID']));
        }

        $conversationManager = new ConversationManager();

        switch ($action) {
            case 'getMessages':
                $messages = $conversationManager->getConversation($idOrder);
                // Mark incoming as read when admin views
                $conversationManager->markConversationAsRead($idOrder);
                die(json_encode(['success' => true, 'messages' => $messages]));

            case 'sendMessage':
                $this->sendMessage($idOrder, $conversationManager, $employee);
                break;

            case 'markRead':
                $conversationManager->markConversationAsRead($idOrder);
                die(json_encode(['success' => true]));

            default:
                http_response_code(400);
                die(json_encode(['error' => 'Unknown action']));
        }
    }

    /**
     * Authenticate admin employee via module-specific secure token.
     *
     * The token format is: {id_employee}:{hmac}
     * Generated in the hook with the module's internal secret.
     */
    private function getAdminEmployee(): ?Employee
    {
        $token = Tools::getValue('token');
        if (empty($token)) {
            return null;
        }

        // Token format: id_employee:hmac_signature
        $parts = explode(':', $token, 2);
        if (count($parts) !== 2) {
            return null;
        }

        $idEmployee = (int) $parts[0];
        $signature  = $parts[1];

        if (!$idEmployee || empty($signature)) {
            return null;
        }

        // Verify HMAC
        $secret   = WhatsAppNotifier::getChatSecret();
        $expected = hash_hmac('sha256', (string) $idEmployee, $secret);

        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $employee = new Employee($idEmployee);
        if (!Validate::isLoadedObject($employee) || !$employee->active) {
            return null;
        }

        return $employee;
    }


    private function sendMessage(int $idOrder, ConversationManager $manager, Employee $employee)
    {
        $messageText = Tools::getValue('message');
        if (empty($messageText)) {
            die(json_encode(['success' => false, 'error' => 'Empty message']));
        }

        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            die(json_encode(['success' => false, 'error' => 'Order not found']));
        }

        $address = new Address((int) $order->id_address_delivery);
        $phone = $address->phone_mobile ?: $address->phone;

        $module = Module::getInstanceByName('whatsappnotifier');
        $phone = $module->formatPhoneNumber($phone, $address);

        try {
            $provider = ProviderFactory::create(Configuration::get('WHATSAPP_PROVIDER'));
            $sent = $provider->sendMessage($phone, $messageText);

            // Defense in depth: a provider may return false instead of throwing.
            if (!$sent) {
                throw new Exception('Provider reported the message was not sent');
            }

            $msgId = $manager->saveMessage(
                $idOrder,
                (int) $order->id_customer,
                $phone,
                $messageText,
                'outgoing',
                'admin',
                (int) $employee->id,
                null,
                'sent'
            );

            die(json_encode(['success' => true, 'id' => $msgId]));
        } catch (Exception $e) {
            // Save failed message to conversation
            $manager->saveMessage(
                $idOrder,
                (int) $order->id_customer,
                $phone,
                $messageText,
                'outgoing',
                'admin',
                (int) $employee->id,
                null,
                'failed'
            );

            die(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }
}
