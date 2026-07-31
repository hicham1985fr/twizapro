<?php
class PDF extends PDFCore
{
    public function render($display = true)
    {
        if ($this->template === self::TEMPLATE_DELIVERY_SLIP) {
            // Replace pdf_renderer with a custom-sized one for 100x100mm thermal labels
            $this->pdf_renderer = new DeliverySlipPDFGenerator(
                (bool) Configuration::get('PS_PDF_USE_CACHE'),
                'P'
            );
        }
        return parent::render($display);
    }
}

/**
 * Custom PDFGenerator for delivery slips - 100x100mm format
 */
class DeliverySlipPDFGenerator extends PDFGenerator
{
    public function __construct($use_cache = false, $orientation = 'P')
    {
        // Call TCPDF constructor directly with 100x100mm
        TCPDF::__construct($orientation, 'mm', array(100, 100), true, 'UTF-8', $use_cache, false);
        $this->setRTL(Context::getContext()->language->is_rtl);

        // Thermal printer margins - minimal for max content area
        $this->SetMargins(2, 2, 2);
        $this->SetAutoPageBreak(true, 1);
        $this->setPrintHeader(false);
        $this->setPrintFooter(false);
        $this->SetFont('dejavusans', '', 8);
    }

    // Override Footer to prevent any footer rendering
    public function Footer()
    {
        // No footer for delivery slips
    }
}
