# Installation Guide - WhatsApp Order Notifier

This guide provides detailed instructions for installing and configuring the WhatsApp Order Notifier module for PrestaShop 8.

## Pre-Installation Checklist

Before installing the module, ensure you have:

- [ ] PrestaShop 8.0.0 or higher installed
- [ ] PHP 8.1 or higher
- [ ] FTP or SFTP access to your server (for manual installation)
- [ ] Access to PrestaShop Back Office with administrator privileges
- [ ] A WhatsApp API provider account (Wasender or custom)
- [ ] API credentials from your WhatsApp provider

## Installation Methods

### Method 1: Back Office Upload (Recommended)

1. **Download the Module**
   - Download the `whatsappnotifier.zip` file

2. **Access Module Manager**
   - Log in to your PrestaShop Back Office
   - Navigate to: **Modules → Module Manager**

3. **Upload Module**
   - Click the **"Upload a module"** button (top right)
   - Click **"Select file"** or drag and drop the ZIP file
   - Wait for the upload to complete

4. **Install Module**
   - The module will appear in the list
   - Click **"Install"** button
   - Wait for installation to complete
   - You should see a success message

5. **Configure Module**
   - Click **"Configure"** button
   - Proceed to the Configuration section below

### Method 2: Manual FTP Installation

1. **Extract Module Files**
   - Extract the ZIP file on your computer
   - You should have a folder named `whatsappnotifier`

2. **Upload via FTP**
   - Connect to your server via FTP/SFTP
   - Navigate to: `/modules/`
   - Upload the entire `whatsappnotifier` folder
   - Ensure all files are uploaded correctly

3. **Set Permissions**
   ```bash
   chmod 755 /path/to/prestashop/modules/whatsappnotifier
   chmod 644 /path/to/prestashop/modules/whatsappnotifier/*.php
   chmod 755 /path/to/prestashop/modules/whatsappnotifier/classes
   chmod 644 /path/to/prestashop/modules/whatsappnotifier/classes/*.php
   ```

4. **Install via Back Office**
   - Log in to PrestaShop Back Office
   - Go to: **Modules → Module Manager**
   - Search for "WhatsApp Order Notifier"
   - Click **"Install"**

### Method 3: Command Line Installation (Advanced)

```bash
# Navigate to PrestaShop root directory
cd /path/to/prestashop

# Extract module to modules directory
unzip whatsappnotifier.zip -d modules/

# Set correct permissions
chmod -R 755 modules/whatsappnotifier

# Install via CLI (if available)
php bin/console prestashop:module install whatsappnotifier
```

## Post-Installation Steps

### 1. Verify Installation

After installation, verify:

- Module appears in **Modules → Module Manager**
- Status shows as "Enabled"
- "Configure" button is available
- No error messages in PrestaShop logs

### 2. Check Database Tables

Verify the database table was created:

```sql
SHOW TABLES LIKE '%whatsapp_order_state_template%';
```

Expected result: `ps_whatsapp_order_state_template`

## Configuration

### Step 1: Global Settings

1. **Navigate to Module Configuration**
   - Modules → Module Manager
   - Search: "WhatsApp Order Notifier"
   - Click: "Configure"

2. **Enable WhatsApp Notifications**
   - Toggle: **ON**
   - This activates the module globally

3. **Select Provider**
   - Choose: **Wasender API** or **Generic HTTP Provider**
   - Based on your WhatsApp API service

4. **Email Notification Mode**
   - **Replace Email**: WhatsApp only (email disabled)
   - **Keep Email**: Both WhatsApp and email sent
   - Recommendation: Keep both initially for testing

5. **Default Message Template**
   ```
   Hello {customer_name}, your order {order_reference} has been updated to: {order_status}. Thank you for your purchase!
   ```
   - Customize as needed
   - Use available variables (see README)

6. **Click "Save"**

### Step 2: Provider Configuration

#### For Wasender API

1. **API URL**
   - Default: `https://api.wasender.com/api/v1/send`
   - Change only if using different endpoint

2. **Token**
   - Enter your Wasender authentication token
   - Get this from your Wasender account dashboard

3. **Test Configuration**
   - Save settings
   - Place a test order
   - Check logs for confirmation

#### For Generic HTTP Provider

1. **API URL**
   - Enter your WhatsApp API endpoint
   - Example: `https://api.yourprovider.com/v1/messages`

2. **Headers (JSON format)**
   ```json
   {
     "Authorization": "Bearer YOUR_API_TOKEN",
     "Content-Type": "application/json"
   }
   ```

3. **Payload Mapping (JSON format)**
   ```json
   {
     "to": "{phone}",
     "message": "{message}"
   }
   ```
   
   For nested structures:
   ```json
   {
     "data.recipient": "{phone}",
     "data.text": "{message}"
   }
   ```

4. **Save and Test**

### Step 3: Order State Templates

Configure templates for specific order states:

1. **Scroll to "Order State Message Templates" Section**

2. **Configure Each Relevant State**

   **Payment Accepted:**
   - Enable: ✓
   - Template:
   ```
   Thank you {customer_name}! Your payment for order {order_reference} has been received. We're processing your order now.
   ```

   **Processing:**
   - Enable: ✓
   - Template:
   ```
   Good news {customer_name}! Your order {order_reference} is being prepared. We'll notify you once it's shipped.
   ```

   **Shipped:**
   - Enable: ✓
   - Template:
   ```
   Your order {order_reference} is on its way! Track your package for delivery updates. Thank you for choosing {shop_name}!
   ```

   **Delivered:**
   - Enable: ✓
   - Template:
   ```
   Your order {order_reference} has been delivered! We hope you love your purchase. Thank you!
   ```

   **Canceled:**
   - Enable: ✓ (optional)
   - Template:
   ```
   Your order {order_reference} has been canceled. If you have questions, please contact us at {shop_name}.
   ```

   **Refunded:**
   - Enable: ✓
   - Template:
   ```
   Your refund for order {order_reference} has been processed. Amount: {order_total}. Please allow 3-5 business days.
   ```

3. **Save Each Configuration**

## Testing

### Test Scenario 1: New Order

1. **Place Test Order**
   - Use your own phone number
   - Complete checkout process

2. **Change Order Status**
   - Go to: Orders → Orders
   - Select test order
   - Change status to "Payment accepted"

3. **Verify WhatsApp Message**
   - Check your WhatsApp
   - Verify message received
   - Check message content

4. **Check Logs**
   - Advanced Parameters → Logs
   - Filter by: WhatsAppNotifier
   - Verify success message

### Test Scenario 2: Multiple Status Changes

1. Update order through workflow:
   - Payment accepted → Success message
   - Processing → Success message
   - Shipped → Success message
   - Delivered → Success message

2. Verify each message:
   - Correct template used
   - Variables replaced correctly
   - Timing is appropriate

### Test Scenario 3: Error Handling

1. **Invalid Phone Number**
   - Update customer phone to invalid number
   - Change order status
   - Check logs for appropriate error

2. **Invalid Provider Credentials**
   - Enter wrong API token
   - Change order status
   - Verify error logged, order processing continues

## Common Installation Issues

### Issue 1: Module Not Appearing

**Symptoms:** Module doesn't appear in Module Manager

**Solutions:**
1. Clear PrestaShop cache:
   - Advanced Parameters → Performance → Clear Cache
2. Verify file permissions:
   ```bash
   chmod -R 755 modules/whatsappnotifier
   ```
3. Check module structure:
   - Ensure `whatsappnotifier.php` is in root
   - Verify all required files present

### Issue 2: Database Table Not Created

**Symptoms:** Installation fails with database error

**Solutions:**
1. Check database permissions
2. Manually create table:
   ```sql
   CREATE TABLE IF NOT EXISTS `ps_whatsapp_order_state_template` (
     `id_whatsapp_template` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
     `id_order_state` INT(11) UNSIGNED NOT NULL,
     `id_shop` INT(11) UNSIGNED NOT NULL,
     `enabled` TINYINT(1) NOT NULL DEFAULT 0,
     `message_template` TEXT,
     `date_add` DATETIME NOT NULL,
     `date_upd` DATETIME NOT NULL,
     PRIMARY KEY (`id_whatsapp_template`),
     UNIQUE KEY `unique_state_shop` (`id_order_state`, `id_shop`)
   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
   ```
3. Try reinstalling module

### Issue 3: Hook Not Triggering

**Symptoms:** Order status changes but no WhatsApp sent

**Solutions:**
1. Verify module is enabled
2. Check hook registration:
   - Modules → Positions
   - Search for: actionOrderStatusPostUpdate
   - Verify whatsappnotifier is listed
3. Re-register hook:
   - Uninstall module
   - Reinstall module

### Issue 4: Provider Connection Errors

**Symptoms:** Logs show connection failures

**Solutions:**
1. Verify API credentials
2. Check API endpoint is accessible
3. Test with curl:
   ```bash
   curl -X POST https://api.wasender.com/api/v1/send \
     -H "Content-Type: application/json" \
     -d '{"phone":"+212600000000","message":"test","token":"YOUR_TOKEN"}'
   ```
4. Check server firewall settings
5. Verify SSL/TLS settings

## Multistore Configuration

For multistore setups:

1. **Configure Each Shop Separately**
   - Switch shop context (top of page)
   - Configure module for each shop
   - Settings are shop-specific

2. **Default Configuration**
   - Set up main shop first
   - Copy settings to other shops manually
   - Adjust as needed per shop

3. **Testing**
   - Test each shop individually
   - Verify correct shop name in messages
   - Check logs per shop

## Security Hardening

After installation, consider:

1. **Restrict Module Access**
   - Configure employee permissions
   - Limit configuration access

2. **API Security**
   - Use HTTPS only
   - Rotate API tokens regularly
   - Monitor API usage

3. **Phone Number Privacy**
   - Ensure compliance with GDPR
   - Document data processing
   - Update privacy policy

## Next Steps

After successful installation:

1. [ ] Test with real orders
2. [ ] Monitor logs for errors
3. [ ] Customize templates per brand
4. [ ] Set up monitoring/alerts
5. [ ] Train staff on configuration
6. [ ] Document your setup
7. [ ] Schedule regular reviews

## Support

If you encounter issues:

1. Check PrestaShop logs
2. Review provider documentation
3. Verify configuration settings
4. Test with minimal setup
5. Contact support with:
   - PrestaShop version
   - PHP version
   - Error logs
   - Configuration screenshots

## Uninstallation

To remove the module:

1. **Back Office Method**
   - Modules → Module Manager
   - Search: WhatsApp Order Notifier
   - Click: Uninstall
   - Confirm action

2. **What Gets Removed**
   - Module files (if deleted)
   - Database tables
   - Configuration values
   - Hook registrations

3. **What Persists**
   - Order history
   - Customer data
   - Logs (until manually cleared)

**Note:** Uninstallation is irreversible. Backup before proceeding.
