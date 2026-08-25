<?php
/**
 * « Devenir partenaire » — the dedicated partnership page and its form.
 *
 * URL: /devenir-partenaire (see Twizacontent::hookModuleRoutes), or
 *      index.php?fc=module&module=twizacontent&controller=partner
 *
 * The brief (TWIZA_Formulaire_Devenir_Partenaire_Redirection) asks for one
 * thing above all: the « Devenir partenaire » CTA must land on a page that
 * shows the partnership form directly — never on the customer-support contact
 * form — and the confirmation must appear on that same page.
 *
 * Flow: a failed POST re-renders in place with the values kept, so nothing is
 * retyped; a successful one redirects back to this same URL with ?envoi=ok so
 * a refresh cannot file the request twice. Either way the customer never
 * leaves /devenir-partenaire.
 *
 * All customer-facing copy lives in the template (FR + AR side by side, the
 * convention the theme's own pages use). This controller only ever emits
 * error CODES, so the two never drift apart.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'twizacontent/classes/TwizaPartner.php';

class TwizacontentPartnerModuleFrontController extends ModuleFrontController
{
    /** @var array error codes raised by this submission, keyed by field */
    protected $twErrors = [];

    /** @var array the values to put back in the form after a failed POST */
    protected $twValues = [];

    /** @var string reference of the request just filed, when arriving via ?envoi=ok */
    protected $twSentRef = '';

    public function init()
    {
        parent::init();
        TwizaPartner::ensureTable();

        $this->twValues = [
            'profile' => '',
            'organisation' => '',
            'manager' => '',
            'email' => '',
            'phone' => '',
            'city' => '',
            'partnership' => '',
            'message' => '',
            'consent' => false,
        ];

        // A CTA may name the profile it speaks for: « Rejoindre l'écosystème
        // TWIZA » on the artisans page is a maker knocking, so the select
        // arrives already set to « Artisan / Coopérative » rather than asking
        // again what the visitor just clicked. Only a value from the known
        // vocabulary is taken, so the parameter cannot put anything else into
        // the form — and postProcess() rebuilds twValues from the POST, so a
        // failed submission still comes back with what was actually typed.
        $twProfile = (string) Tools::getValue('profil');
        if ($twProfile !== '' && in_array($twProfile, TwizaPartner::profiles(), true)) {
            $this->twValues['profile'] = $twProfile;
        }

        if (Tools::getValue('envoi') === 'ok') {
            $ref = (string) Tools::getValue('ref');
            // Only ever echoed inside the confirmation panel — keep it to the
            // shape reference() produces so nothing else can ride in on it.
            if (preg_match('/^PT-\d{4}-\d{5}$/', $ref)) {
                $this->twSentRef = $ref;
            }
        }
    }

    public function setMedia()
    {
        parent::setMedia();

        // The CDN in front of twiza.pro serves static assets with
        // `max-age=604800` and ignores mtime, so an edited stylesheet stays
        // stale for up to a week — and it caches per encoding, so a curl check
        // can come back fresh while the browser still gets the old file. The
        // theme's answer is to version the FILENAME (twiza.4.css, custom.4.js);
        // this page follows it. Bump the number on EVERY edit to either file.
        // It starts above 1 because the earlier numbers were already poisoned in
        // the CDN while building this page — the count tracks cache generations,
        // not releases.
        $this->registerStylesheet(
            'twiza-partner',
            'modules/twizacontent/views/css/partner.4.css',
            ['media' => 'all', 'priority' => 200]
        );
        $this->registerJavascript(
            'twiza-partner',
            'modules/twizacontent/views/js/partner.4.js',
            ['position' => 'bottom', 'priority' => 200]
        );
    }

    public function postProcess()
    {
        if (!Tools::isSubmit('submitTwizaPartner')) {
            return;
        }

        $v = [
            'profile' => trim((string) Tools::getValue('tw_profile')),
            'organisation' => trim((string) Tools::getValue('tw_organisation')),
            'manager' => trim((string) Tools::getValue('tw_manager')),
            'email' => trim((string) Tools::getValue('tw_email')),
            'phone' => trim((string) Tools::getValue('tw_phone')),
            'city' => trim((string) Tools::getValue('tw_city')),
            'partnership' => trim((string) Tools::getValue('tw_partnership')),
            'message' => trim((string) Tools::getValue('tw_message')),
            'consent' => (bool) Tools::getValue('tw_consent'),
        ];
        $this->twValues = $v;

        // Bots fill every field they find; this one is hidden from people.
        if (trim((string) Tools::getValue('tw_website')) !== '') {
            $this->twErrors['global'] = 'spam';

            return;
        }

        if (TwizaPartner::recentCountForIp() >= TwizaPartner::RATE_LIMIT) {
            $this->twErrors['global'] = 'rate';

            return;
        }

        if (!in_array($v['profile'], TwizaPartner::profiles(), true)) {
            $this->twErrors['profile'] = 'required';
        }
        if (Tools::strlen($v['organisation']) < 2 || Tools::strlen($v['organisation']) > 191) {
            $this->twErrors['organisation'] = 'required';
        }
        if (Tools::strlen($v['manager']) < 2 || Tools::strlen($v['manager']) > 191) {
            $this->twErrors['manager'] = 'required';
        }
        if (!Validate::isEmail($v['email'])) {
            $this->twErrors['email'] = 'email';
        }
        if ($v['phone'] === '' || !Validate::isPhoneNumber($v['phone'])) {
            $this->twErrors['phone'] = 'phone';
        }
        if (Tools::strlen($v['city']) < 2 || Tools::strlen($v['city']) > 191) {
            $this->twErrors['city'] = 'required';
        }
        if (!in_array($v['partnership'], TwizaPartner::partnershipTypes(), true)) {
            $this->twErrors['partnership'] = 'required';
        }
        if (Tools::strlen($v['message']) < 20) {
            $this->twErrors['message'] = 'short';
        } elseif (Tools::strlen($v['message']) > TwizaPartner::MAX_MESSAGE) {
            $this->twErrors['message'] = 'long';
        }
        if (!$v['consent']) {
            $this->twErrors['consent'] = 'required';
        }

        $doc = $this->twHandleUpload();
        if ($doc === false) {
            // twHandleUpload has already recorded the precise reason.
            $doc = ['stored' => '', 'name' => ''];
        }

        if ($this->twErrors) {
            // Nothing was written, so a rejected upload is simply dropped —
            // the customer re-attaches it with the corrected form.
            if ($doc['stored'] !== '') {
                @unlink(TwizaPartner::uploadDir() . $doc['stored']);
            }

            return;
        }

        $id = TwizaPartner::add([
            'profile' => $v['profile'],
            'organisation' => $v['organisation'],
            'manager' => $v['manager'],
            'email' => $v['email'],
            'phone' => $v['phone'],
            'city' => $v['city'],
            'partnership' => $v['partnership'],
            'message' => strip_tags($v['message']),
            'document' => $doc['stored'],
            'document_name' => $doc['name'],
        ]);

        if (!$id) {
            $this->twErrors['global'] = 'store';

            return;
        }

        $ref = TwizaPartner::reference($id);
        if ($this->twNotify($id, $ref, $v, $doc)) {
            TwizaPartner::markMailSent($id);
        }

        // POST → redirect → GET: the confirmation shows on this same page, and
        // a refresh re-reads it instead of filing the request a second time.
        Tools::redirect($this->context->link->getModuleLink(
            'twizacontent',
            'partner',
            ['envoi' => 'ok', 'ref' => $ref]
        ));
    }

    public function initContent()
    {
        parent::initContent();

        $this->context->smarty->assign([
            'tw_is_rtl' => (bool) $this->context->language->is_rtl,
            'tw_errors' => $this->twErrors,
            'tw_values' => $this->twValues,
            'tw_sent_ref' => $this->twSentRef,
            'tw_profiles' => TwizaPartner::profiles(),
            'tw_partnerships' => TwizaPartner::partnershipTypes(),
            'tw_max_message' => TwizaPartner::MAX_MESSAGE,
            'tw_max_upload_mb' => (int) round(TwizaPartner::MAX_UPLOAD / 1048576),
            'tw_extensions' => TwizaPartner::allowedExtensions(),
            'tw_contact_email' => TwizaPartner::notifyEmail(),
            'tw_action' => $this->context->link->getModuleLink('twizacontent', 'partner'),
            // Which CMS page is the privacy policy is a shop answer, not a
            // theme one — BO ▸ Twiza — Contenu ▸ « Pages & catégories ».
            'tw_privacy_url' => $this->context->link->getCMSLink($this->module->mapId('privacy')),
            'tw_help_url' => $this->context->link->getPageLink('contact', true),
        ]);

        $this->setTemplate('module:twizacontent/views/templates/front/partner.tpl');
    }

    /* =====================================================================
       UPLOAD
       ===================================================================== */
    /**
     * Move the optional deck into _PS_UPLOAD_DIR_ under a name we invent.
     *
     * The stored name is never derived from the uploaded one: the extension
     * comes from a whitelist and the stem is random, so neither a crafted
     * filename nor a double extension can produce something the web server
     * would treat as code — belt to the "deny from all" braces of the
     * directory itself.
     *
     * @return array{stored:string,name:string}|false false once an error is recorded
     */
    protected function twHandleUpload()
    {
        $empty = ['stored' => '', 'name' => ''];

        if (empty($_FILES['tw_document']) || !isset($_FILES['tw_document']['error'])) {
            return $empty;
        }
        $f = $_FILES['tw_document'];

        if ((int) $f['error'] === UPLOAD_ERR_NO_FILE) {
            return $empty; // the field is optional
        }
        if ((int) $f['error'] === UPLOAD_ERR_INI_SIZE || (int) $f['error'] === UPLOAD_ERR_FORM_SIZE) {
            $this->twErrors['document'] = 'size';

            return false;
        }
        if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $this->twErrors['document'] = 'upload';

            return false;
        }
        if ((int) $f['size'] <= 0 || (int) $f['size'] > TwizaPartner::MAX_UPLOAD) {
            $this->twErrors['document'] = 'size';

            return false;
        }

        $original = (string) $f['name'];
        $ext = Tools::strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (!in_array($ext, TwizaPartner::allowedExtensions(), true)) {
            $this->twErrors['document'] = 'type';

            return false;
        }

        if (!TwizaPartner::ensureUploadDir()) {
            $this->twErrors['document'] = 'upload';

            return false;
        }

        $stored = date('Ymd') . '-' . Tools::passwdGen(20, 'NO_NUMERIC') . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], TwizaPartner::uploadDir() . $stored)) {
            $this->twErrors['document'] = 'upload';

            return false;
        }
        @chmod(TwizaPartner::uploadDir() . $stored, 0644);

        return [
            'stored' => $stored,
            // Kept only so staff see what the sender called it; never used as a path.
            'name' => Tools::substr(preg_replace('/[\r\n\t]+/', ' ', $original), 0, 255),
        ];
    }

    /* =====================================================================
       NOTIFICATION
       ===================================================================== */
    /** Tell the partnerships mailbox a request came in. Never fatal: the row is already stored. */
    protected function twNotify($id, $ref, array $v, array $doc)
    {
        $to = TwizaPartner::notifyEmail();
        if (!Validate::isEmail($to)) {
            return false;
        }

        // The staff notification is written in French — twiza.pro's operators
        // read it, not the sender — so it is sent through the FR catalogue
        // whatever language the sender was browsing in.
        $idLang = (int) Language::getIdByIso('fr');
        if (!$idLang) {
            $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        }

        $attachment = null;
        $path = TwizaPartner::uploadDir() . $doc['stored'];
        if ($doc['stored'] !== '' && is_file($path) && filesize($path) <= TwizaPartner::MAX_UPLOAD) {
            $attachment = [
                'content' => file_get_contents($path),
                'name' => $doc['name'] !== '' ? $doc['name'] : $doc['stored'],
                'mime' => 'application/octet-stream',
            ];
        }

        try {
            return (bool) Mail::Send(
                $idLang,
                'twiza_partner',
                'Demande de partenariat ' . $ref . ' — ' . $v['organisation'],
                [
                    '{reference}' => $ref,
                    '{profile}' => $v['profile'],
                    '{organisation}' => $v['organisation'],
                    '{manager}' => $v['manager'],
                    '{email}' => $v['email'],
                    '{phone}' => $v['phone'],
                    '{city}' => $v['city'],
                    '{partnership}' => $v['partnership'],
                    '{message}' => nl2br(Tools::htmlentitiesUTF8(strip_tags($v['message']))),
                    '{document}' => $doc['name'] !== '' ? $doc['name'] : '—',
                    '{date}' => date('d/m/Y H:i'),
                ],
                $to,
                null,
                (string) Configuration::get('PS_SHOP_EMAIL'),
                (string) Configuration::get('PS_SHOP_NAME'),
                $attachment,
                null,
                _PS_MODULE_DIR_ . 'twizacontent/mails/',
                false,
                (int) $this->context->shop->id,
                null,
                $v['email'] // Reply-To: hitting « Répondre » writes to the partner.
            );
        } catch (Exception $e) {
            return false;
        }
    }

    /* =====================================================================
       PAGE CHROME
       ===================================================================== */
    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        $page['page_name'] = 'twiza-partner';
        // Deliberately NOT 'twiza-home'. The dynamic-page controller sets that
        // class because it renders homepage section partials; this page renders
        // none of them, and the class drags in `.twiza-home a { color: inherit }`,
        // which silently flattens every link on the page to body ink. The design
        // tokens this page uses live on :root, so they arrive without it.
        $page['body_classes']['twiza-partner'] = true;
        $page['meta']['title'] = $this->context->language->is_rtl
            ? 'كن شريكًا لتويزا'
            : 'Devenir partenaire de TWIZA';
        $page['meta']['description'] = $this->context->language->is_rtl
            ? 'انضمّ إلى شبكة تويزا: تعاونيات، مؤسسات، شركات وشركاء يثمّنون الصناعة التقليدية المغربية والمجالات الترابية.'
            : 'Rejoignez le réseau TWIZA : coopératives, institutions, entreprises et partenaires qui valorisent l\'artisanat marocain et ses territoires.';

        return $page;
    }

    /** Breadcrumb: Accueil ▸ Devenir partenaire, as the brief's visual draws it. */
    public function getBreadcrumbLinks()
    {
        $links = parent::getBreadcrumbLinks();
        $links['links'][] = [
            'title' => $this->context->language->is_rtl ? 'كن شريكًا' : 'Devenir partenaire',
            'url' => '',
        ];

        return $links;
    }
}
