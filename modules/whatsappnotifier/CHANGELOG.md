# Changelog

All notable changes to the WhatsApp Order Notifier module will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2025-01-31

### Added
- Initial release of WhatsApp Order Notifier module
- Support for PrestaShop 8.x
- Multi-provider architecture with provider interface
- Wasender API provider implementation
- Generic HTTP provider for custom integrations
- Per-order-state message templates
- Global default message template with fallback
- Dynamic template variable replacement system
- Option to replace email notifications or send both
- Full multistore support
- Comprehensive logging via PrestaShopLogger
- Database table for storing order state templates
- Back office configuration interface
- Order state-specific template management
- Phone number formatting and validation
- Error handling and exception management
- Security measures (input validation, SQL injection prevention)
- Complete documentation (README, INSTALLATION, DEVELOPER)

### Features
- **Hook Implementation**: `actionOrderStatusPostUpdate` for automatic notifications
- **Template Variables**: 
  - {customer_name}
  - {customer_firstname}
  - {customer_lastname}
  - {customer_phone}
  - {order_reference}
  - {order_id}
  - {order_status}
  - {order_total}
  - {order_date}
  - {shop_name}
- **Provider System**:
  - Factory pattern for provider management
  - Interface-based provider implementation
  - Easy extensibility for new providers
- **Configuration**:
  - Global enable/disable toggle
  - Provider selection
  - Provider-specific settings
  - Default message template
  - Per-order-state templates

### Technical Details
- PHP 8.1+ compatibility
- PSR-compliant code structure
- SOLID principles implementation
- No core file overrides
- Database-driven template management
- Secure HTTP requests with timeout
- Comprehensive error logging

### Documentation
- README.md with complete feature overview
- INSTALLATION.md with step-by-step setup guide
- DEVELOPER.md with architecture and extension guide
- Inline code documentation with PHPDoc
- Configuration examples
- Troubleshooting guides

### Security
- Input validation and sanitization
- SQL injection prevention (pSQL usage)
- XSS prevention (safeOutput)
- Phone number validation
- API credential protection
- Directory access prevention (index.php files)

## [3.0.2] - 2026-07-01

### Added
- New `actionEmailSendBefore` hook: the **Replace Email Notifications** option now actually suppresses the native PrestaShop order-status email when WhatsApp handles the notification (previously the toggle only wrote a log line and did nothing).
- Upgrade script `upgrade/upgrade-3.0.2.php` registers the new hook on existing installs.

### Fixed
- The **External Webhook URL** field on the configuration page is now saved (and URL-validated). Previously the field was rendered but its value was silently discarded, so outbound webhooks to Zapier/Make/n8n never fired.

### Changed
- Email replacement is conservative and fail-safe: the status email is cancelled only when notifications + replacement are enabled, the email matches the order's current-state template, a WhatsApp template is enabled for that state, and the delivery address has a usable phone number. In every other case the email is left untouched so the customer is never left without a notification.
- Removed the misleading "Email notification replaced" log stub from the order-status hook.

## [3.0.1] - 2026-06-30

### Security
- Inbound webhook validation is now **fail-closed**: requests are rejected when no webhook secret is configured, and unsigned webhooks are never accepted.
- Added an **Inbound Webhook Secret** field to the module configuration so the secret can be set from the back office.
- Sensitive data (message payloads, phone numbers, customer messages, provider responses, webhook signatures) is no longer written to logs by default. A new **Debug Logging** switch (OFF by default) gates verbose logging.

### Fixed
- Normalized provider failure handling: `GenericHTTPProvider` now throws on failure consistently with `WasenderAPIProvider`. Failed sends are no longer recorded with status `sent`.
- The order-page chat AJAX endpoint now checks the actual send result and returns an error on failure (message stored as `failed`).

## [Unreleased]

### Planned Features
- Additional provider integrations (Twilio, MessageBird, etc.)
- Bulk template import/export functionality
- Template preview in back office
- Customer opt-in/opt-out management
- Message scheduling capabilities
- Multi-language template support
- Rich message support (images, buttons)
- Delivery status tracking
- Analytics dashboard
- Message queue for high-volume stores
- A/B testing for message templates
- Customer segmentation for targeted messages

### Potential Improvements
- Provider auto-discovery mechanism
- Template version control
- Message delivery retry logic
- Rate limiting for API calls
- Webhook support for delivery notifications
- Integration with customer service modules
- Advanced template conditionals
- Message personalization engine
- Compliance management (GDPR, opt-outs)
- Performance monitoring

## Version History

### Version Numbering
- **Major**: Breaking changes, significant rewrites
- **Minor**: New features, non-breaking additions
- **Patch**: Bug fixes, minor improvements

### Upgrade Notes

#### From 0.x to 1.0.0
- Initial public release
- Database migration not required (new installation)
- No configuration migration needed

## Contributing

See DEVELOPER.md for contribution guidelines.

## Support

For issues, questions, or feature requests:
- Check documentation first
- Review changelog for known issues
- Contact support with version information

---

**Note**: This module follows semantic versioning. Backwards compatibility is maintained within major versions.
