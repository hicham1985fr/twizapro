<?php
/**
 * Front controller for dynamic Twiza pages.
 * URL: index.php?fc=module&module=twizacontent&controller=page&slug=<slug>
 *
 * Loads the page's active sections (ordered), resolves each into a view-model
 * via the section catalog, and renders them through views/templates/front/page.tpl.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'twizacontent/classes/TwizaBuilder.php';

class TwizacontentPageModuleFrontController extends ModuleFrontController
{
    /** @var array|null resolved {page, sections} */
    protected $twPage = null;

    public function init()
    {
        parent::init();

        $slug = TwizaBuilder::sanitizeSlug(Tools::getValue('slug'));
        $idLang = (int) $this->context->language->id;
        $this->twPage = $this->module->resolveDynamicPage($slug, $idLang);
    }

    public function setMedia()
    {
        parent::setMedia();
        $this->registerStylesheet(
            'twiza-sections',
            'modules/twizacontent/views/css/sections.css',
            ['media' => 'all', 'priority' => 200]
        );
    }

    public function initContent()
    {
        parent::initContent();

        if (!$this->twPage) {
            // Unknown or inactive page → proper 404.
            header('HTTP/1.1 404 Not Found');
            $this->setTemplate('errors/not-found.tpl');
            return;
        }

        $this->context->smarty->assign([
            'tw_sections' => $this->twPage['sections'],
            'tw_page' => $this->twPage['page'],
            'tw_is_rtl' => (bool) $this->context->language->is_rtl,
        ]);

        $this->setTemplate('module:twizacontent/views/templates/front/page.tpl');
    }

    /** Inject the page's own meta title/description. */
    public function getTemplateVarPage()
    {
        $page = parent::getTemplateVarPage();
        if (is_array($this->twPage) && !empty($this->twPage['page'])) {
            $idLang = (int) $this->context->language->id;
            $lang = isset($this->twPage['page']['lang'][$idLang]) ? $this->twPage['page']['lang'][$idLang] : null;
            if ($lang) {
                $title = $lang['meta_title'] !== '' ? $lang['meta_title'] : $lang['title'];
                if ($title !== '') {
                    $page['meta']['title'] = $title;
                }
                if ($lang['meta_description'] !== '') {
                    $page['meta']['description'] = $lang['meta_description'];
                }
            }
            $page['page_name'] = 'twiza-dynamic';
            $page['body_classes']['twiza-home'] = true;
            $page['body_classes']['twiza-dynamic'] = true;
        }
        return $page;
    }

    /** Breadcrumb: Home ▸ <page title>. */
    public function getBreadcrumbLinks()
    {
        $links = parent::getBreadcrumbLinks();
        if (is_array($this->twPage) && !empty($this->twPage['page'])) {
            $idLang = (int) $this->context->language->id;
            $lang = isset($this->twPage['page']['lang'][$idLang]) ? $this->twPage['page']['lang'][$idLang] : null;
            $links['links'][] = [
                'title' => $lang ? $lang['title'] : $this->twPage['page']['slug'],
                'url' => '',
            ];
        }
        return $links;
    }
}
