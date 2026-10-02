<?php
/**
 * TWIZA Solidarity — turning a cooperative's membership into an account it can
 * actually sign in to.
 *
 * ┌────────────────────────────────────────────────────────────────────────┐
 * │  WHY THIS EXISTS.                                                      │
 * │                                                                        │
 * │  On 2026-09-08 the module held 196 cooperative memberships and exactly │
 * │  TWO of them could be signed into. The other 194 pointed at a customer │
 * │  whose address ended in `.invalid` — the TLD reserved so that nothing  │
 * │  can ever route to it — and whose `active` flag was 0. `grant()`       │
 * │  requires an existing customer id, and nothing in the module ever      │
 * │  created that customer, activated it, gave it a real address or told   │
 * │  anybody it existed. `membership.granted` had fired once, ever.        │
 * │                                                                        │
 * │  So every screen said 196 accounts and no cooperative had ever signed  │
 * │  in. 906 offers sat as empty drafts, seven subsystems had never seen a │
 * │  row, and all of it was waiting on this one gate.                      │
 * └────────────────────────────────────────────────────────────────────────┘
 *
 * WHAT IT DOES NOT DO — and this is load-bearing
 *
 * It does NOT infer anything. `CooperativeMembershipService` says it plainly:
 * there is no `inferMembership()` and no `linkByEmail()`, because a customer
 * whose address resembles a cooperative's is not that cooperative. This
 * service keeps that invariant intact. The employee names the cooperative and
 * types the address; the pairing is still an explicit act, and the membership
 * half is still `grant()`.
 *
 * NO PASSWORD IS EVER GENERATED, STORED OR SENT
 *
 * A password this module invents is a password this module has to transmit,
 * and a credential sent through mail is a credential in a mailbox forever.
 * Instead the customer is stamped with PrestaShop's own reset token and the
 * cooperative follows a link to choose their own. The token expires on the
 * shop's own `PS_PASSWD_RESET_VALIDITY`, and this service never reads, logs or
 * returns the hash beside it.
 *
 * THE PLACEHOLDER IS CONVERTED, NOT REPLACED
 *
 * A seeded row already carries the tenant link, the grant date, the employee
 * who made it and every audit event since. Creating a fresh customer would
 * strand all of that behind an id nobody looks up. So the existing customer is
 * given the real address and activated, and the membership is left alone.
 *
 * WHAT THE AUDIT EVENT CARRIES
 *
 * The customer id, the cooperative id, the employee, the action — and no
 * address. SSP-2 §6: this table records no name, email, phone, address or IP,
 * and an invitation is not the exception that starts.
 *
 * @license Proprietary
 */

declare(strict_types=1);

namespace Twiza\Solidarity\Application\Access;

use Twiza\Solidarity\Domain\Access\CooperativeRole;
use Twiza\Solidarity\Domain\Access\SspAuditAction;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeRepository;
use Twiza\Solidarity\Infrastructure\Persistence\CooperativeUserRepository;

final class CooperativeInvitationService
{
    /** @var CooperativeUserRepository */
    private $users;

    /** @var CooperativeRepository */
    private $cooperatives;

    /** @var CooperativeMembershipService */
    private $memberships;

    /** @var SspAuditService */
    private $audit;

    /**
     * @var callable|null fn(int $idCustomer, string $email, string $link): bool
     *                    Injected so a test can prove the whole flow without
     *                    sending mail to a real address.
     */
    private $mailer;

    public function __construct(
        ?CooperativeUserRepository $users = null,
        ?CooperativeRepository $cooperatives = null,
        ?CooperativeMembershipService $memberships = null,
        ?SspAuditService $audit = null,
        ?callable $mailer = null
    ) {
        $this->users = $users ?: new CooperativeUserRepository();
        $this->cooperatives = $cooperatives ?: new CooperativeRepository();
        $this->memberships = $memberships ?: new CooperativeMembershipService();
        $this->audit = $audit ?: new SspAuditService();
        $this->mailer = $mailer;
    }

    /**
     * Invite one cooperative to sign in.
     *
     * @return array{ok:bool, message:string, id_customer?:int, created?:bool, converted?:bool}
     */
    public function invite(
        int $idCooperative,
        string $email,
        string $firstname,
        string $lastname,
        int $idEmployee
    ): array {
        /* Same first line as every other write in this namespace: an employee,
           or nothing. There is no path here from a customer session. */
        if ($idEmployee < 1) {
            return self::fail('An invitation can only be sent by a signed-in employee.');
        }

        $email = trim($email);
        $firstname = trim($firstname);
        $lastname = trim($lastname);

        if ($idCooperative < 1) {
            return self::fail('Choose a cooperative.');
        }

        if (!\Validate::isEmail($email)) {
            return self::fail('That is not a valid email address.');
        }

        /* An address nothing can deliver to would produce a green result line
           and no invitation. Refusing is the only honest answer. */
        if (CooperativeUserRepository::isUnroutable($email)) {
            return self::fail('That address is on a reserved domain that can never receive mail.');
        }

        if ($firstname === '' || $lastname === '') {
            return self::fail('A first and last name are required — the invitation is addressed to a person.');
        }

        $cooperative = $this->cooperatives->find($idCooperative);

        if ($cooperative === null) {
            return self::fail('That cooperative does not exist.');
        }

        /* Does this cooperative already have somebody who can sign in? Inviting
           a second person is a real need, but it is not this method's: it would
           have to decide whose account the address belongs to. Refuse and say
           which action to take instead. */
        $members = $this->users->membersOfCooperative($idCooperative);

        $placeholder = null;
        foreach ($members as $member) {
            if ($this->users->customerIsReachable((int) $member['id_customer'])) {
                return self::fail('This cooperative already has an account that can sign in.'
                    . ' Revoke it first, or reset its password from the customer screen.');
            }
            if ($placeholder === null) {
                $placeholder = $member;
            }
        }

        /* PrestaShop requires a unique customer email. A collision has to be
           refused at the form; the colliding customer's identity is not
           returned, because a form must not confirm who owns an address. */
        $exceptCustomer = $placeholder === null ? 0 : (int) $placeholder['id_customer'];
        $collision = $this->users->customerIdForEmail($email, $exceptCustomer);

        if ($collision > 0) {
            return self::fail('Another customer account already uses that address.');
        }

        $converted = false;
        $created = false;

        if ($placeholder !== null) {
            $idCustomer = (int) $placeholder['id_customer'];
            $customer = new \Customer($idCustomer);

            if (!\Validate::isLoadedObject($customer)) {
                return self::fail('The membership points at a customer that no longer exists.');
            }

            $customer->email = $email;
            $customer->firstname = $firstname;
            $customer->lastname = $lastname;
            $customer->active = 1;

            if (!$customer->update()) {
                return self::fail('PrestaShop refused to update that customer.');
            }

            $converted = true;
        } else {
            $customer = new \Customer();
            $customer->email = $email;
            $customer->firstname = $firstname;
            $customer->lastname = $lastname;
            $customer->active = 1;
            /* A password is required by the object and is immediately
               unusable: it is random, it is never returned, and the invitation
               link is what actually lets anybody in. */
            $customer->passwd = \Tools::hash(\Tools::passwdGen(32, 'BOTH'));

            if (!$customer->add()) {
                return self::fail('PrestaShop refused to create that customer.');
            }

            $idCustomer = (int) $customer->id;
            $created = true;

            $grant = $this->memberships->grant(
                $idCustomer,
                $idCooperative,
                CooperativeRole::OWNER,
                $idEmployee,
                'Created by invitation.'
            );

            if (!($grant['ok'] ?? false)) {
                return self::fail((string) ($grant['error'] ?? $grant['message'] ?? 'The membership could not be granted.'));
            }
        }

        /* The credential half. PrestaShop's own mechanism, with the shop's own
           validity window — nothing invented here. */
        $customer->stampResetPasswordToken();
        $customer->update();

        $link = \Context::getContext()->link->getPageLink('password', true, null, [
            'token' => $customer->secure_key,
            'id_customer' => (int) $customer->id,
            'reset_token' => $customer->reset_password_token,
        ]);

        $sent = $this->send($idCustomer, $email, $firstname, $lastname, (string) $link,
            (string) $cooperative['legal_name']);

        /* The membership recorder, because that is what this is: the same
           table, the same shape, and it carries no address (SSP-2 §6). */
        $this->audit->recordMembership(
            SspAuditAction::MEMBERSHIP_INVITED,
            $idEmployee,
            $idCustomer,
            $idCooperative,
            $placeholder === null ? CooperativeRole::OWNER : (string) $placeholder['role'],
            $sent ? 'invitation sent' : 'invitation could not be delivered'
        );

        if (!$sent) {
            return [
                'ok' => false,
                'message' => 'The account is ready but the invitation mail could not be sent.'
                    . ' Use the customer screen to send a password reset.',
                'id_customer' => $idCustomer,
                'created' => $created,
                'converted' => $converted,
            ];
        }

        return [
            'ok' => true,
            'message' => 'Invitation sent.',
            'id_customer' => $idCustomer,
            'created' => $created,
            'converted' => $converted,
        ];
    }

    /**
     * Deliver the invitation.
     *
     * The injected mailer wins when there is one, which is how the tests cover
     * every branch above without a message leaving the building.
     */
    private function send(
        int $idCustomer,
        string $email,
        string $firstname,
        string $lastname,
        string $link,
        string $cooperativeName
    ): bool {
        if ($this->mailer !== null) {
            return (bool) call_user_func($this->mailer, $idCustomer, $email, $link);
        }

        $context = \Context::getContext();
        $idLang = (int) $context->language->id;

        return (bool) \Mail::Send(
            $idLang,
            'ts_cooperative_invitation',
            \Context::getContext()->getTranslator()->trans(
                'Your TWIZA cooperative space',
                [],
                'Modules.Twizasolidarity.Admin'
            ),
            [
                '{firstname}' => $firstname,
                '{lastname}' => $lastname,
                '{cooperative}' => $cooperativeName,
                '{link}' => $link,
            ],
            $email,
            trim($firstname . ' ' . $lastname),
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . 'twizasolidarity/mails/'
        );
    }

    /** @return array{ok:bool, message:string} */
    private static function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }
}
