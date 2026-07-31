<?php

global $_MODULE;
$_MODULE = array();

// ps_cashondelivery.php
$_MODULE['<{ps_cashondelivery}prestashop>ps_cashondelivery_' . md5('Cash on delivery (COD)')] = 'Paiement à la livraison';
$_MODULE['<{ps_cashondelivery}prestashop>ps_cashondelivery_' . md5('Accept cash payments on delivery to make it easy for customers to purchase on your store.')] = 'Acceptez les paiements en espèces à la livraison pour faciliter les achats de vos clients sur votre boutique.';
$_MODULE['<{ps_cashondelivery}prestashop>ps_cashondelivery_' . md5('Pay by Cash on Delivery')] = 'Payer à la livraison';

// TPL: hook/displayOrderConfirmation.tpl
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('Your order on %s is complete.')] = 'Votre commande sur %s est terminée.';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('You have chosen the cash on delivery method.')] = 'Vous avez choisi le paiement à la livraison.';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('Your order will be sent very soon.')] = 'Votre commande sera envoyée très prochainement.';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('For any questions or for further information, please contact our')] = 'Pour toute question ou information complémentaire, veuillez contacter notre';
$_MODULE['<{ps_cashondelivery}prestashop>displayorderconfirmation_' . md5('customer support')] = 'service client';

// TPL: hook/paymentOptions-additionalInformation.tpl
$_MODULE['<{ps_cashondelivery}prestashop>paymentoptions-additionalinformation_' . md5('You pay for the merchandise upon delivery')] = 'Vous payez la marchandise à la livraison';
