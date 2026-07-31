<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class MyCards extends Module
{
    public function __construct()
    {
        $this->name = 'mycards';
        $this->tab = 'front_office_features';
        $this->version = '1.0.0';
        $this->author = 'Your Name';
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('My Cards');
        $this->description = $this->l('Display 4 customizable cards with image, text, and links.');

        $this->ps_versions_compliancy = ['min' => '1.7', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        return parent::install() &&
            $this->registerHook('displayHome') &&
            $this->createConfigValues();
    }

    public function uninstall()
    {
        return parent::uninstall() && $this->deleteConfigValues();
    }

    private function createConfigValues()
    {
        for ($i = 1; $i <= 4; $i++) {
            Configuration::updateValue("MYCARDS_IMG{$i}", '');
            Configuration::updateValue("MYCARDS_TEXT{$i}", "Default text for card {$i}");
            Configuration::updateValue("MYCARDS_LINK{$i}", '#');
        }
        return true;
    }

    private function deleteConfigValues()
    {
        for ($i = 1; $i <= 4; $i++) {
            Configuration::deleteByName("MYCARDS_IMG{$i}");
            Configuration::deleteByName("MYCARDS_TEXT{$i}");
            Configuration::deleteByName("MYCARDS_LINK{$i}");
        }
        return true;
    }

    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submit'.$this->name)) {
            for ($i = 1; $i <= 4; $i++) {
                $text = Tools::getValue("MYCARDS_TEXT{$i}");
                $link = Tools::getValue("MYCARDS_LINK{$i}");
                Configuration::updateValue("MYCARDS_TEXT{$i}", $text);
                Configuration::updateValue("MYCARDS_LINK{$i}", $link);

                if (isset($_FILES["MYCARDS_IMG{$i}"]) && $_FILES["MYCARDS_IMG{$i}"]['error'] === 0) {
                    $fileName = $_FILES["MYCARDS_IMG{$i}"]['name'];
                    $filePath = _PS_MODULE_DIR_.$this->name.'/views/img/'.$fileName;
                    if (move_uploaded_file($_FILES["MYCARDS_IMG{$i}"]['tmp_name'], $filePath)) {
                        Configuration::updateValue("MYCARDS_IMG{$i}", $fileName);
                    } else {
                        $output .= $this->displayError($this->l('Image upload failed for card ').$i);
                    }
                }
            }
            $output .= $this->displayConfirmation($this->l('Settings updated'));
        }
        return $output.$this->displayForm();
    }

    public function displayForm()
    {
        $fields_form = [];
        for ($i = 1; $i <= 4; $i++) {
            $fields_form[] = [
                'form' => [
                    'legend' => [
                        'title' => $this->l("Card {$i} Settings"),
                    ],
                    'input' => [
                        [
                            'type' => 'file',
                            'label' => $this->l("Card {$i} Image"),
                            'name' => "MYCARDS_IMG{$i}",
                        ],
                        [
                            'type' => 'text',
                            'label' => $this->l("Card {$i} Text"),
                            'name' => "MYCARDS_TEXT{$i}",
                        ],
                        [
                            'type' => 'text',
                            'label' => $this->l("Card {$i} Link"),
                            'name' => "MYCARDS_LINK{$i}",
                        ],
                    ],
                    'submit' => [
                        'title' => $this->l('Save'),
                    ],
                ],
            ];
        }

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submit'.$this->name;
        $helper->currentIndex = AdminController::$currentIndex.'&configure='.$this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = [
            'fields_value' => $this->getConfigFormValues(),
        ];

        return $helper->generateForm($fields_form);
    }

    public function getConfigFormValues()
    {
        $values = [];
        for ($i = 1; $i <= 4; $i++) {
            $values["MYCARDS_IMG{$i}"] = Configuration::get("MYCARDS_IMG{$i}");
            $values["MYCARDS_TEXT{$i}"] = Configuration::get("MYCARDS_TEXT{$i}");
            $values["MYCARDS_LINK{$i}"] = Configuration::get("MYCARDS_LINK{$i}");
        }
        return $values;
    }

    public function hookDisplayHome($params)
    {
        $cards = [];
        for ($i = 1; $i <= 4; $i++) {
            $cards[] = [
                'img' => Configuration::get("MYCARDS_IMG{$i}"),
                'text' => Configuration::get("MYCARDS_TEXT{$i}"),
                'link' => Configuration::get("MYCARDS_LINK{$i}"),
            ];
        }
        $this->context->smarty->assign([
            'cards' => $cards,
            'module_dir' => _MODULE_DIR_.$this->name.'/views/img/',
        ]);
        return $this->display(__FILE__, 'views/templates/hook/mycards.tpl');
    }
}
