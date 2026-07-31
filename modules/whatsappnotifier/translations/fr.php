<?php

global $_MODULE;
$_MODULE = [];

// Module info
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_2f259eca6c69a001701552ce8c55bc6e'] = 'WhatsApp Notificateur de Commande';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d2d0c9f72c27df8c8b37bbd8641cc05b'] = 'Envoyer des notifications WhatsApp aux clients lors du changement de statut de commande.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_876f23178c29dc2552c0b48bf23cd9bd'] = 'Êtes-vous sûr de vouloir désinstaller ce module ?';

// Configuration page
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f4f70727dc34561dfde1a3c529b6205c'] = 'Paramètres';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c9cc8cce247e49bae79f15173ce97354'] = 'Sauvegarder';

// Global Settings
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_8b7ccad4347c4ceeef7a82d52c70b9c3'] = 'Paramètres Généraux WhatsApp';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_3c6e0b8a9c15224a8228b9a98ca1531d'] = 'Oui';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_7fa3b767c460b54a2be4d49030b349c7'] = 'Non';

// Enable WhatsApp
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e8b7e61e6f6a6e2e7b4c8f5e4f3c2b1a'] = 'Activer les Notifications WhatsApp';

// Provider
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6'] = 'Fournisseur WhatsApp';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7'] = 'Wasender API';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8'] = 'Fournisseur HTTP Générique';

// Replace Email
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9'] = 'Remplacer les Notifications Email';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0'] = 'Si activé, les notifications par email seront désactivées. Si désactivé, WhatsApp et email seront envoyés.';

// Default Template
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1'] = 'Modèle de Message par Défaut';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2'] = 'Variables disponibles : {customer_name}, {customer_firstname}, {customer_lastname}, {customer_phone}, {order_reference}, {order_id}, {order_status}, {order_total}, {order_date}, {shop_name}, {product_list}';

// Wasender Settings
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3'] = 'URL API Wasender';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c9d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4'] = 'Token Wasender';

// Generic Settings
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d0e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5'] = 'URL API Générique';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e1f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6'] = 'En-têtes API Générique (JSON)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f2a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7'] = 'Exemple : {"Authorization": "Bearer token", "Content-Type": "application/json"}';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a3b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8'] = 'Mappage de Charge Utile Générique (JSON)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b4c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9'] = 'Exemple : {"to": "{phone}", "body": "{message}"}';

// Webhook URL field
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_url_label'] = 'URL Webhook Externe (Optionnel)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_url_desc'] = 'Envoyer les événements webhook vers une URL externe (Zapier, Make.com, n8n, etc.). Laisser vide pour désactiver.';

// Order State Templates
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c5d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0'] = 'Modèles de Messages par État de Commande';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d6e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1'] = 'Configurez les modèles de messages WhatsApp pour chaque état de commande. Si aucun modèle n\'est défini, le modèle par défaut sera utilisé.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_available_vars_label'] = 'Variables disponibles :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e7f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2'] = 'État de Commande';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f8a9b0c1d2e3f4a5b6c7d8e9f0a1b2c3'] = 'Activé';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a9b0c1d2e3f4a5b6c7d8e9f0a1b2c3d4'] = 'Modèle de Message';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b0c1d2e3f4a5b6c7d8e9f0a1b2c3d4e5'] = 'Action';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c1d2e3f4a5b6c7d8e9f0a1b2c3d4e5f6'] = 'Utiliser le modèle par défaut si vide';

// Messages
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d2e3f4a5b6c7d8e9f0a1b2c3d4e5f6a7'] = 'Paramètres mis à jour avec succès';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e3f4a5b6c7d8e9f0a1b2c3d4e5f6a7b8'] = 'URL API Wasender invalide';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f4a5b6c7d8e9f0a1b2c3d4e5f6a7b8c9'] = 'URL API Générique invalide';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a5b6c7d8e9f0a1b2c3d4e5f6a7b8c9d0'] = 'Modèle d\'état de commande enregistré avec succès';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b6c7d8e9f0a1b2c3d4e5f6a7b8c9d0e1'] = 'Erreur lors de l\'enregistrement du modèle : ';

// Template variables description
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c7d8e9f0a1b2c3d4e5f6a7b8c9d0e1f2'] = 'Variables disponibles :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d8e9f0a1b2c3d4e5f6a7b8c9d0e1f2a3'] = '{customer_name} - Nom complet du client';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e9f0a1b2c3d4e5f6a7b8c9d0e1f2a3b4'] = '{customer_firstname} - Prénom du client';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f0a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5'] = '{customer_lastname} - Nom de famille du client';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6'] = '{customer_phone} - Numéro de téléphone du client';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7'] = '{order_reference} - Référence de commande';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_c3d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8'] = '{order_id} - ID de commande';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_d4e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9'] = '{order_status} - Statut de commande actuel';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_e5f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0'] = '{order_total} - Total de la commande avec devise';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_f6a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1'] = '{order_date} - Date de la commande';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_a7b8c9d0e1f2a3b4c5d6e7f8a9b0c1d2'] = '{shop_name} - Nom de la boutique';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_product_list_var'] = '{product_list} - Liste des produits (nom, quantité, prix)';

// Test WhatsApp API section
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_api_title'] = 'Tester l\'API WhatsApp';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_api_desc'] = 'Envoyer un message de test pour vérifier la configuration de votre API WhatsApp.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_phone_number'] = 'Numéro de Téléphone';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_phone_hint'] = 'Entrez le numéro de téléphone avec l\'indicatif pays (ex: +212612345678) ou format local (0612345678)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_message'] = 'Message de Test';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_send_test'] = 'Envoyer le Message de Test';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_required'] = 'Le numéro de téléphone et le message sont requis pour le test.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_success'] = 'Message de test envoyé avec succès !';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_phone'] = 'Téléphone :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_check'] = 'Vérifiez votre WhatsApp pour confirmer la réception.';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_failed'] = 'Échec de l\'envoi du message de test :';

// Webhook Integration section
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_title'] = 'Intégration Webhook';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_desc'] = 'Utilisez les webhooks pour intégrer les notifications WhatsApp avec des systèmes externes (Zapier, Make.com, n8n, etc.)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_url'] = 'URL du Webhook :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_copied'] = 'URL du Webhook copiée !';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_copy_url'] = 'Copier l\'URL';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_events'] = 'Événements Webhook';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_events_desc'] = 'Le webhook sera déclenché lors de ces événements :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_event_status_changed'] = 'Quand le statut de la commande change';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_event_msg_sent'] = 'Quand un message WhatsApp est envoyé avec succès';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_event_msg_failed'] = 'Quand un message WhatsApp échoue';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_payload'] = 'Exemple de Charge Utile Webhook';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_webhook_title'] = 'Tester le Webhook';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_webhook_url_label'] = 'URL Webhook Externe (Optionnel)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_test_webhook_url_desc'] = 'Entrez une URL externe pour tester l\'envoi du webhook (ex: webhook.site, Zapier, Make.com)';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_send_test_webhook'] = 'Envoyer le Webhook de Test';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_test_success'] = 'Webhook de test envoyé avec succès à :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_test_payload'] = 'Charge utile du webhook de test :';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_webhook_test_failed'] = 'Échec du test du webhook :';

// Additional messages
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_1'] = 'Configuration';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_2'] = 'Paramètres globaux';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_3'] = 'Modèles par état';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_4'] = 'Documentation';
$_MODULE['<{whatsappnotifier}prestashop>whatsappnotifier_5'] = 'Support';
