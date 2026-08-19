<?php

class PDFGenerator extends PDFGeneratorCore
{
    public const DEFAULT_FONT = 'dejavusans';

    public function __construct($use_cache = false, $orientation = 'P')
    {
        parent::__construct($use_cache, $orientation);
    }

    public function setFontForLang($iso_lang)
    {
        if (array_key_exists($iso_lang, $this->font_by_lang)) {
            $this->font = $this->font_by_lang[$iso_lang];
        } else {
            $this->font = self::DEFAULT_FONT;
        }

        $this->setHeaderFont([$this->font, '', PDF_FONT_SIZE_MAIN, '', false]);
        $this->setFooterFont([$this->font, '', PDF_FONT_SIZE_MAIN, '', false]);

        $this->setFont($this->font, '', PDF_FONT_SIZE_MAIN, '', false);
    }

    public function Footer()
    {
        $this->writeHTML($this->footer);
        /* Assigning FontFamily by hand left TCPDF's metrics on whatever font
           the footer ended with; SetFont() is the same intent, done through
           the API that also loads the font. */
        $this->SetFont(self::DEFAULT_FONT, '', PDF_FONT_SIZE_MAIN);

        /* « 1 / 2 » used to print as two empty boxes at the foot of every PDF
           this shop produces. pdf/pagination.tpl writes TCPDF's PAGE GROUP
           aliases, {:png:} and {:ptg:}, and TCPDF only recognises an alias in
           a unicode font — which dejavusans is — when it is wrapped in a
           second pair of braces. Unwrapped, the alias was never substituted
           and TCPDF rendered the raw marker. getAliasNumPage() and
           getAliasNbPages() return the document's own aliases already wrapped
           the way the current font needs. */
        $this->writeHTML(str_replace(
            ['{:png:}', '{:ptg:}'],
            [$this->getAliasNumPage(), $this->getAliasNbPages()],
            (string) $this->pagination
        ));
    }
}
