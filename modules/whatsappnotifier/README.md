# WhatsApp Order Notifier Module for PrestaShop 8

A professional PrestaShop 8 module that sends WhatsApp notifications to customers when their order status changes, providing a modern alternative or complement to email notifications.

## Features

### Core Functionality
- ✅ Send WhatsApp messages on order status changes
- ✅ Multi-provider architecture (easily extensible)
- ✅ Per-order-state message templates
- ✅ Global default template with fallback
- ✅ Option to replace or complement email notifications
- ✅ Full multistore support
- ✅ Comprehensive logging

### Supported Providers
1. **Wasender API** - Pre-configured provider for Wasender service
2. **Generic HTTP** - Flexible provider supporting any HTTP-based WhatsApp API

### Template System
- Custom message templates for each order state
- Enable/disable WhatsApp per order state
- Dynamic variable replacement
- Fallback to global default template

### Available Template Variables
- `{customer_name}` - Full customer name
- `{customer_firstname}` - Customer first name
- `{customer_lastname}` - Customer last name
- `{customer_phone}` - Customer phone number
- `{order_reference}` - Order reference number
- `{order_id}` - Order ID
- `{order_status}` - Current order status name
- `{order_total}` - Order total with currency
- `{order_date}` - Order date
- `{shop_name}` - Shop name

## Requirements

- PrestaShop 8.0.0 or higher
- PHP 8.1 or higher
- Active WhatsApp API provider account (Wasender or custom)

## Installation

### Method 1: Manual Installation
1. Download the module ZIP file
2. Go to PrestaShop Back Office → Modules → Module Manager
3. Click "Upload a module"
4. Select the ZIP file and upload
5. Click "Install" when prompted
6. Configure the module settings

### Method 2: FTP Upload
1. Extract the module to `/modules/whatsappnotifier/`
2. Go to Modules → Module Manager
3. Search for "WhatsApp Order Notifier"
4. Click "Install"
5. Configure the module settings

## Configuration

### Global Settings

1. **Enable WhatsApp Notifications**
   - Toggle to activate/deactivate the module globally

2. **WhatsApp Provider**
   - Select your WhatsApp API provider
   - Options: Wasender API, Generic HTTP Provider

3. **Replace Email Notifications**
   - Yes: WhatsApp replaces email (email disabled)
   - No: Both WhatsApp and email are sent

4. **Default Message Template**
   - Fallback template used when no state-specific template is defined
   - Supports all template variables

### Provider Configuration

#### Wasender API Provider
1. **API URL**: Your Wasender API endpoint (default: `https://api.wasender.com/api/v1/send`)
2. **Token**: Your Wasender authentication token

**Request Format:**
```json
{
  "phone": "+212600000000",
  "message": "Your message here",
  "token": "your-token"
}
```

#### Generic HTTP Provider
1. **API URL**: Your custom WhatsApp API endpoint
2. **Headers (JSON)**: Custom HTTP headers
   ```json
   {
     "Authorization": "Bearer YOUR_TOKEN",
     "Content-Type": "application/json"
   }
   ```
3. **Payload Mapping (JSON)**: Map phone and message to your API structure
   ```json
   {
     "to": "{phone}",
     "body": "{message}"
   }
   ```
   
   Supports nested objects:
   ```json
   {
     "data.phone": "{phone}",
     "data.message": "{message}"
   }
   ```

### Order State Templates

Configure individual templates for each order state:

1. Navigate to the **Order State Message Templates** section
2. For each order state:
   - **Enable**: Check to send WhatsApp for this state
   - **Message Template**: Enter custom message (leave empty to use default)
   - **Save**: Click to save the configuration

**Example Templates:**

**Order Confirmed:**
```
Hello {customer_name}! Your order {order_reference} has been confirmed. We're preparing it for shipment. Thank you for choosing {shop_name}!
```

**Shipped:**
```
Great news {customer_name}! Your order {order_reference} has been shipped and is on its way. Track your package to stay updated.
```

**Delivered:**
```
Your order {order_reference} has been delivered! We hope you enjoy your purchase. Thank you for shopping with {shop_name}!
```

## Architecture

### Directory Structure
```
whatsappnotifier/
├── classes/
│   ├── providers/
│   │   ├── WasenderAPIProvider.php
│   │   └── GenericHTTPProvider.php
│   ├── WhatsAppProviderInterface.php
│   ├── ProviderFactory.php
│   ├── OrderStateTemplateManager.php
│   └── TemplateResolver.php
├── translations/
├── whatsappnotifier.php (Main module class)
├── config.xml
└── README.md
```

### Key Components

#### 1. WhatsAppProviderInterface
Defines the contract all providers must implement:
- `sendMessage(string $phone, string $message): bool`
- `validateConfiguration(): bool`
- `getName(): string`

#### 2. Provider Implementations
- **WasenderAPIProvider**: Wasender API integration
- **GenericHTTPProvider**: Flexible HTTP provider

#### 3. ProviderFactory
Factory pattern for creating provider instances. Supports:
- Provider registration
- Dynamic provider loading
- Validation

#### 4. OrderStateTemplateManager
Manages database operations for order state templates:
- Save/update templates
- Retrieve templates
- Bulk import/export
- Per-shop configuration

#### 5. TemplateResolver
Resolves message templates with actual data:
- Variable replacement
- Template validation
- Preview functionality

### Database Schema

**Table: `ps_whatsapp_order_state_template`**
```sql
CREATE TABLE `ps_whatsapp_order_state_template` (
  `id_whatsapp_template` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `id_order_state` INT(11) UNSIGNED NOT NULL,
  `id_shop` INT(11) UNSIGNED NOT NULL,
  `enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `message_template` TEXT,
  `date_add` DATETIME NOT NULL,
  `date_upd` DATETIME NOT NULL,
  PRIMARY KEY (`id_whatsapp_template`),
  UNIQUE KEY `unique_state_shop` (`id_order_state`, `id_shop`)
);
```

## Extending the Module

### Adding a New Provider

1. Create a new provider class implementing `WhatsAppProviderInterface`:

```php
<?php
class MyCustomProvider implements WhatsAppProviderInterface
{
    public function sendMessage(string $phone, string $message): bool
    {
        // Your implementation
    }
    
    public function validateConfiguration(): bool
    {
        // Validate your config
    }
    
    public function getName(): string
    {
        return 'My Custom Provider';
    }
}
```

2. Register the provider in `ProviderFactory::PROVIDERS`:

```php
private const PROVIDERS = [
    'wasender' => WasenderAPIProvider::class,
    'generic' => GenericHTTPProvider::class,
    'mycustom' => MyCustomProvider::class, // Add here
];
```

3. Add configuration fields to the module form if needed

### Adding New Template Variables

Edit `TemplateResolver::AVAILABLE_VARIABLES` and update the `resolve()` method:

```php
private const AVAILABLE_VARIABLES = [
    // ... existing variables
    '{custom_variable}',
];

// In resolve() method:
$replacements = [
    // ... existing replacements
    '{custom_variable}' => $yourCustomValue,
];
```

## Troubleshooting

### Messages Not Sending

1. **Check module is enabled**: Configuration → Enable WhatsApp Notifications
2. **Verify provider configuration**: Ensure API URL and credentials are correct
3. **Check logs**: Tools → Logs → Filter by "WhatsAppNotifier"
4. **Verify customer phone**: Customer must have a valid phone number
5. **Test provider connection**: Check provider API status

### Common Errors

**"Invalid phone number"**
- Ensure phone numbers include country code
- Check phone number format in customer address

**"Provider configuration invalid"**
- Verify all required provider fields are filled
- Check API credentials are correct

**"Template not found"**
- Verify order state template is configured
- Check default template is set

### Logs

All operations are logged via `PrestaShopLogger`:
- Success messages: Level 1 (Informative)
- Warnings: Level 2 (Warning)
- Errors: Level 3 (Error)

Access logs: **Advanced Parameters → Logs**

Filter by: `WhatsAppNotifier`

## Security Considerations

### Data Protection
- Phone numbers are sanitized before sending
- Templates are escaped to prevent XSS
- Database queries use prepared statements
- All configuration values are validated

### API Security
- Tokens/credentials stored in Configuration table
- HTTPS recommended for API endpoints
- Request timeout prevents hanging requests
- Error messages don't expose sensitive data

## Performance

### Optimization
- Non-blocking HTTP requests
- 30-second timeout on API calls
- Minimal database queries
- Efficient template caching

### Scalability
- Works with multistore setups
- Per-shop configuration
- Handles high-volume orders

## Support

### Getting Help
1. Check this README
2. Review PrestaShop logs
3. Verify provider documentation
4. Contact module support

### Reporting Issues
When reporting issues, include:
- PrestaShop version
- PHP version
- Module version
- Error logs
- Steps to reproduce

## License

MIT License - See LICENSE file for details

## Credits

Developed by Your Company
Copyright © 2025

## Changelog

### Version 1.0.0 (2025-01-31)
- Initial release
- Wasender API provider
- Generic HTTP provider
- Per-order-state templates
- Multistore support
- Comprehensive logging
