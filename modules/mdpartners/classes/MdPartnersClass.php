<?php

class MdPartnersClass extends ObjectModel
{
    public $id_md_partner;
    public $title;
    public $position;
    public $description;
    public $image;
    public $alt;
    public $link;
    public $active = true;

    /**
     * @see ObjectModel::$definition
     */
    public static $definition = array(
        'table' => 'md_partner',
        'primary' => 'id_md_partner',
        'multilang' => true,
        'multilang_shop' => true,
        'fields' => array(
            'position'    => array('type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'),
            'image'       => array('type' => self::TYPE_STRING, 'validate' => 'isGenericName'),
            'active'      => array('type' => self::TYPE_BOOL),

            /* Lang fields */
            'description'  => array('type' => self::TYPE_HTML, 'lang' => true, 'validate' => 'isCleanHtml'),
            'title'        => array('type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName'),
            'link'         => array('type' => self::TYPE_STRING, 'lang' => true, 'required' => true, 'validate' => 'isGenericName'),
            'alt'          => array('type' => self::TYPE_STRING, 'lang' => true, 'validate' => 'isGenericName'),
        ),
    );

    /**
     * Adds current sport as a new Object to the database
     *
     * @param bool $autoDate    Automatically set `date_upd` and `date_add` columns
     * @param bool $nullValues Whether we want to use NULL values instead of empty quotes values
     *
     * @return bool Indicates whether the Partner has been successfully added
     * @throws
     * @throws
     */
    public function add($autoDate = true, $nullValues = false)
    {
        $this->position = (int) $this->getMaxPosition() + 1;
        return parent::add($autoDate, $nullValues);
    }

    /**
     * @return int MAX Position Partner
     */
    public static function getMaxPosition()
    {
        $query = new DbQuery();
        $query->select('MAX(position)');
        $query->from('md_partner', 'eg');

        $response = Db::getInstance()->getRow($query);

        if ($response['MAX(position)'] == null){
            return -1;
        }
        return $response['MAX(position)'];
    }

    /**
     * @param $way int
     * @param $position int Position Partner
     * @return bool
     * @throws
     */
    public function updatePosition($way, $position)
    {
        $query = new DbQuery();
        $query->select('eg.`id_md_partner`, eg.`position`');
        $query->from('md_partner', 'eg');
        $query->orderBy('eg.`position` ASC');
        $tabs = Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS($query);

        if (!$tabs ) {
            return false;
        }

        foreach ($tabs as $tab) {
            if ((int) $tab['id_md_partner'] == (int) $this->id) {
                $moved_tab = $tab;
            }
        }

        if (!isset($moved_tab) || !isset($position)) {
            return false;
        }

        // < and > statements rather than BETWEEN operator
        // since BETWEEN is treated differently according to databases
        return (Db::getInstance()->execute('
            UPDATE `'._DB_PREFIX_.'md_partner`
            SET `position`= `position` '.($way ? '- 1' : '+ 1').'
            WHERE `position`
            '.($way
                    ? '> '.(int)$moved_tab['position'].' AND `position` <= '.(int)$position
                    : '< '.(int)$moved_tab['position'].' AND `position` >= '.(int)$position
                ))
            && Db::getInstance()->execute('
            UPDATE `'._DB_PREFIX_.'md_partner`
            SET `position` = '.(int)$position.'
            WHERE `id_md_partner` = '.(int)$moved_tab['id_md_partner']));
    }

    /**
     * @param $value string image Partner
     * @return string src
     */
    public static function showImagePartner($value)
    {
        $src = __PS_BASE_URI__. 'modules/mdpartners/views/img/'.$value;
        return $value ? '<img src="'.$src.'" width="80" height="40px" class="img img-thumbnail"/>' : '-';
    }

    /**
     * @param $idLang
     * @return array|bool|null
     * @throws
     */
    public static function getPartners($idLang)
    {
        $query = new DbQuery();
        $query->select('*');
        $query->from('md_partner', 'm');
        $query->leftJoin(
            'md_partner_lang',
            'ml',
            'm.`id_md_partner` = ml.`id_md_partner`'.Shop::addSqlRestrictionOnLang('ml')
        );
        $query->where('ml.`id_lang` = ' .(int) $idLang);
        return Db::getInstance(_PS_USE_SQL_SLAVE_)->executeS($query);
    }
}
