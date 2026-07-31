# Developer Documentation - WhatsApp Order Notifier

## Architecture Overview

This module follows SOLID principles and implements several design patterns to ensure maintainability, extensibility, and testability.

### Design Patterns Used

1. **Factory Pattern** (`ProviderFactory`)
   - Creates provider instances
   - Centralizes provider management
   - Supports dynamic provider registration

2. **Strategy Pattern** (`WhatsAppProviderInterface`)
   - Defines provider contract
   - Allows runtime provider switching
   - Enables easy provider addition

3. **Template Method** (`TemplateResolver`)
   - Variable replacement logic
   - Consistent template processing
   - Extensible variable system

### Class Diagram

```
┌──────────────────────────┐
│   WhatsAppNotifier       │
│   (Main Module)          │
└────────┬─────────────────┘
         │
         ├─────────────────────────────────┐
         │                                 │
         ▼                                 ▼
┌──────────────────┐              ┌──────────────────┐
│ ProviderFactory  │              │ TemplateResolver │
└────────┬─────────┘              └──────────────────┘
         │
         ├──────────────────────┐
         │                      │
         ▼                      ▼
┌──────────────────────┐  ┌──────────────────────┐
│ WasenderAPIProvider  │  │ GenericHTTPProvider  │
└──────────────────────┘  └──────────────────────┘
         │                      │
         └──────────┬───────────┘
                    │
                    ▼
         ┌────────────────────────┐
         │WhatsAppProviderInterface│
         └────────────────────────┘

┌───────────────────────────────┐
│ OrderStateTemplateManager     │
│ (Database Operations)         │
└───────────────────────────────┘
```

## Code Structure

### Main Module Class (`whatsappnotifier.php`)

**Responsibilities:**
- Module lifecycle (install/uninstall)
- Hook registration and handling
- Back office configuration forms
- Global orchestration

**Key Methods:**

```php
// Lifecycle
public function install(): bool
public function uninstall(): bool

// Configuration
public function getContent(): string
private function renderConfigurationForm(): string
private function renderOrderStateTemplatesForm(): string

// Hook handler
public function hookActionOrderStatusPostUpdate(array $params): void

// Utility
private function formatPhoneNumber(string $phone): string
```

### Provider System

#### Interface (`WhatsAppProviderInterface.php`)

```php
interface WhatsAppProviderInterface
{
    public function sendMessage(string $phone, string $message): bool;
    public function validateConfiguration(): bool;
    public function getName(): string;
}
```

#### Implementation Example

```php
class CustomProvider implements WhatsAppProviderInterface
{
    private string $apiUrl;
    private string $apiKey;

    public function __construct()
    {
        // Load configuration
        $this->apiUrl = Configuration::get('CUSTOM_API_URL');
        $this->apiKey = Configuration::get('CUSTOM_API_KEY');
    }

    public function sendMessage(string $phone, string $message): bool
    {
        // Validate before sending
        if (!$this->validateConfiguration()) {
            return false;
        }

        try {
            // Make API call
            $response = $this->makeRequest($phone, $message);
            
            // Log success
            PrestaShopLogger::addLog(
                'Custom Provider: Message sent',
                1,
                null,
                'WhatsAppNotifier'
            );
            
            return true;
        } catch (Exception $e) {
            // Log error
            PrestaShopLogger::addLog(
                'Custom Provider Error: ' . $e->getMessage(),
                3,
                null,
                'WhatsAppNotifier'
            );
            
            return false;
        }
    }

    public function validateConfiguration(): bool
    {
        return !empty($this->apiUrl) && !empty($this->apiKey);
    }

    public function getName(): string
    {
        return 'Custom WhatsApp Provider';
    }

    private function makeRequest(string $phone, string $message)
    {
        // Implementation
    }
}
```

### Database Layer

#### OrderStateTemplateManager

**Database Operations:**

```php
// CRUD operations
saveTemplate(int $idOrderState, int $idShop, bool $enabled, string $messageTemplate): bool
getTemplate(int $idOrderState, int $idShop): ?array
deleteTemplate(int $idOrderState, int $idShop): bool

// Bulk operations
getAllTemplates(int $idShop): array
bulkImport(array $templates, int $idShop): array
export(int $idShop): array

// Helpers
isEnabledForState(int $idOrderState, int $idShop): bool
getMessageTemplate(int $idOrderState, int $idShop): ?string
```

**Database Schema:**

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

### Template System

#### TemplateResolver

**Variable Replacement:**

```php
// Available variables
private const AVAILABLE_VARIABLES = [
    '{customer_name}',
    '{customer_firstname}',
    '{customer_lastname}',
    '{customer_phone}',
    '{order_reference}',
    '{order_id}',
    '{order_status}',
    '{order_total}',
    '{order_date}',
    '{shop_name}',
];

// Resolution
$message = $templateResolver->resolve(
    $order,
    $customer,
    $orderState,
    $customTemplate
);
```

**Adding Custom Variables:**

```php
// 1. Add to AVAILABLE_VARIABLES constant
private const AVAILABLE_VARIABLES = [
    // ... existing
    '{shipping_carrier}',
    '{tracking_number}',
];

// 2. Update resolve() method
$replacements = [
    // ... existing
    '{shipping_carrier}' => $order->getCarrier()->name,
    '{tracking_number}' => $order->getWsShippingNumber(),
];
```

## Hook System

### actionOrderStatusPostUpdate

**When it fires:**
- After order status changes
- After email would be sent (if enabled)

**Parameters:**
```php
[
    'newOrderStatus' => OrderState object,
    'id_order' => int,
    'customer' => Customer object (sometimes),
]
```

**Processing Flow:**

```
1. Check if module enabled
2. Load Order object
3. Load Customer object
4. Get customer address/phone
5. Check if state has WhatsApp enabled
6. Resolve message template
7. Get provider instance
8. Send message
9. Log result
10. (Optional) Prevent email if replacing
```

## Configuration Management

### Configuration Keys

```php
private const CONFIG_KEYS = [
    'WHATSAPP_ENABLED',           // bool
    'WHATSAPP_PROVIDER',          // string
    'WHATSAPP_REPLACE_EMAIL',     // bool
    'WASENDER_API_URL',          // string
    'WASENDER_TOKEN',            // string
    'GENERIC_API_URL',           // string
    'GENERIC_HEADERS',           // JSON string
    'GENERIC_PAYLOAD_MAPPING',   // JSON string
    'WHATSAPP_DEFAULT_TEMPLATE', // string
];
```

### Accessing Configuration

```php
// Get value
$enabled = Configuration::get('WHATSAPP_ENABLED');

// Set value
Configuration::updateValue('WHATSAPP_ENABLED', 1);

// Multi-shop aware
$value = Configuration::get('WHATSAPP_ENABLED', null, null, $idShop);
```

## Error Handling

### Logging Strategy

```php
// Success (Level 1 - Informative)
PrestaShopLogger::addLog(
    'WhatsApp Notifier: Message sent for order ' . $order->reference,
    1,
    null,
    'Order',
    $order->id
);

// Warning (Level 2 - Warning)
PrestaShopLogger::addLog(
    'WhatsApp Notifier: No phone number for customer ' . $customer->id,
    2,
    null,
    'Order',
    $order->id
);

// Error (Level 3 - Error)
PrestaShopLogger::addLog(
    'WhatsApp Notifier Error: ' . $e->getMessage(),
    3,
    $e->getCode(),
    'Order',
    $order->id
);
```

### Exception Handling

```php
try {
    // Risky operation
    $result = $provider->sendMessage($phone, $message);
    
    if (!$result) {
        throw new Exception('Failed to send message');
    }
} catch (Exception $e) {
    // Log error
    PrestaShopLogger::addLog(
        'Error: ' . $e->getMessage(),
        3,
        null,
        'WhatsAppNotifier'
    );
    
    // Don't break order processing
    return;
}
```

## Testing

### Unit Testing (Example with PHPUnit)

```php
class WasenderAPIProviderTest extends TestCase
{
    private WasenderAPIProvider $provider;

    protected function setUp(): void
    {
        Configuration::updateValue('WASENDER_API_URL', 'https://test.api.com');
        Configuration::updateValue('WASENDER_TOKEN', 'test-token');
        
        $this->provider = new WasenderAPIProvider();
    }

    public function testValidateConfiguration()
    {
        $this->assertTrue($this->provider->validateConfiguration());
    }

    public function testGetName()
    {
        $this->assertEquals('Wasender API', $this->provider->getName());
    }

    // Mock API calls for testing
    public function testSendMessage()
    {
        // Would require mocking file_get_contents
        // or using dependency injection
    }
}
```

### Integration Testing

```php
// Test hook execution
$order = new Order(1);
$newStatus = new OrderState(2);

$params = [
    'newOrderStatus' => $newStatus,
    'id_order' => $order->id,
];

$module = new WhatsAppNotifier();
$module->hookActionOrderStatusPostUpdate($params);

// Verify:
// - Message was sent
// - Logs were created
// - Database was updated
```

## Security Considerations

### Input Validation

```php
// Validate phone numbers
private function formatPhoneNumber(string $phone): string
{
    // Remove non-numeric characters
    $phone = preg_replace('/[^0-9]/', '', $phone);
    
    // Validate length
    if (strlen($phone) < 10 || strlen($phone) > 15) {
        throw new Exception('Invalid phone number length');
    }
    
    return $phone;
}

// Validate templates
public function sanitize(string $template): string
{
    $template = strip_tags($template);
    $template = trim($template);
    
    return $template;
}
```

### SQL Injection Prevention

```php
// Always use pSQL for strings
$data = [
    'message_template' => pSQL($messageTemplate, true),
];

// Always cast integers
$idOrderState = (int) $idOrderState;

// Use prepared statements when possible
$db->execute('SELECT * FROM ... WHERE id = ?', [$id]);
```

### XSS Prevention

```php
// In templates/views
echo Tools::safeOutput($variable);

// For HTML attributes
echo htmlspecialchars($variable, ENT_QUOTES, 'UTF-8');
```

## Performance Optimization

### Caching Strategy

```php
// Cache provider instance
private static ?WhatsAppProviderInterface $cachedProvider = null;

public static function getProvider(): WhatsAppProviderInterface
{
    if (self::$cachedProvider === null) {
        self::$cachedProvider = ProviderFactory::create(
            Configuration::get('WHATSAPP_PROVIDER')
        );
    }
    
    return self::$cachedProvider;
}
```

### Database Optimization

```php
// Batch operations when possible
public function bulkImport(array $templates, int $idShop): array
{
    $db = Db::getInstance();
    $db->execute('START TRANSACTION');
    
    try {
        foreach ($templates as $template) {
            $this->saveTemplate(...);
        }
        $db->execute('COMMIT');
    } catch (Exception $e) {
        $db->execute('ROLLBACK');
        throw $e;
    }
}
```

### HTTP Request Optimization

```php
// Set timeout to prevent hanging
private const TIMEOUT = 30;

$options = [
    'http' => [
        'timeout' => self::TIMEOUT,
        'ignore_errors' => true, // Get response even on error
    ],
];
```

## Extending the Module

### Adding a New Provider

1. **Create Provider Class**

```php
// classes/providers/TwilioProvider.php
class TwilioProvider implements WhatsAppProviderInterface
{
    // Implementation
}
```

2. **Register in Factory**

```php
// classes/ProviderFactory.php
private const PROVIDERS = [
    'wasender' => WasenderAPIProvider::class,
    'generic' => GenericHTTPProvider::class,
    'twilio' => TwilioProvider::class, // Add here
];
```

3. **Add Configuration Fields**

```php
// In whatsappnotifier.php, renderConfigurationForm()
[
    'type' => 'text',
    'label' => $this->l('Twilio Account SID'),
    'name' => 'TWILIO_ACCOUNT_SID',
    'size' => 60,
],
[
    'type' => 'text',
    'label' => $this->l('Twilio Auth Token'),
    'name' => 'TWILIO_AUTH_TOKEN',
    'size' => 60,
],
```

4. **Update Configuration Keys**

```php
private const CONFIG_KEYS = [
    // ... existing
    'TWILIO_ACCOUNT_SID',
    'TWILIO_AUTH_TOKEN',
];
```

### Adding Template Variables

```php
// In TemplateResolver.php

// 1. Add to constants
private const AVAILABLE_VARIABLES = [
    // ... existing
    '{custom_field}',
];

// 2. Add to resolve() method
$replacements = [
    // ... existing
    '{custom_field}' => $this->getCustomField($order),
];

// 3. Add helper method
private function getCustomField(Order $order): string
{
    // Your logic
    return 'value';
}
```

### Creating Hooks for Other Events

```php
// Example: Hook for product reviews
public function hookActionCustomerReviewAdded(array $params): void
{
    if (!Configuration::get('WHATSAPP_REVIEW_NOTIFICATIONS')) {
        return;
    }
    
    $review = $params['review'];
    $customer = new Customer($review->id_customer);
    
    // Send review confirmation message
}
```

## Best Practices

1. **Always validate input**
2. **Use try-catch for external API calls**
3. **Log all important operations**
4. **Never expose sensitive data in logs**
5. **Use dependency injection where possible**
6. **Write unit tests for critical logic**
7. **Document complex algorithms**
8. **Follow PrestaShop coding standards**
9. **Keep classes focused (SRP)**
10. **Use interfaces for extensibility**

## Troubleshooting Development Issues

### Debug Mode

Enable PrestaShop debug mode:

```php
// config/defines.inc.php
define('_PS_MODE_DEV_', true);
```

### Logging Debug Information

```php
// Detailed logging during development
PrestaShopLogger::addLog(
    'Debug: ' . print_r($data, true),
    1,
    null,
    'WhatsAppNotifier'
);
```

### Database Debugging

```php
// Enable MySQL logging
$db = Db::getInstance();
$db->execute('SET GLOBAL general_log = "ON"');

// Check queries
tail -f /var/log/mysql/mysql.log
```

## Contributing

When contributing:

1. Fork repository
2. Create feature branch
3. Write tests
4. Document changes
5. Submit pull request
6. Follow coding standards

## Resources

- [PrestaShop DevDocs](https://devdocs.prestashop.com/)
- [PrestaShop Module Development](https://devdocs.prestashop.com/8/modules/)
- [PHP Standards](https://www.php-fig.org/psr/)
- [SOLID Principles](https://en.wikipedia.org/wiki/SOLID)

## License

MIT License - See LICENSE file
