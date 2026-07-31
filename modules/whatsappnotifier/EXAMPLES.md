# Example Configuration Templates

This file contains example configurations for different WhatsApp providers and use cases.

## Wasender API Configuration

### Basic Setup
```
API URL: https://api.wasender.com/api/v1/send
Token: your-wasender-token-here
```

### Request Format
```json
{
  "phone": "+212600000000",
  "message": "Your order has been shipped!",
  "token": "your-token"
}
```

## Generic HTTP Provider - Examples

### Example 1: Twilio WhatsApp API

**API URL:**
```
https://api.twilio.com/2010-04-01/Accounts/YOUR_ACCOUNT_SID/Messages.json
```

**Headers:**
```json
{
  "Authorization": "Basic BASE64_ENCODED_CREDENTIALS",
  "Content-Type": "application/x-www-form-urlencoded"
}
```

**Payload Mapping:**
```json
{
  "To": "whatsapp:{phone}",
  "From": "whatsapp:+14155238886",
  "Body": "{message}"
}
```

### Example 2: MessageBird API

**API URL:**
```
https://conversations.messagebird.com/v1/send
```

**Headers:**
```json
{
  "Authorization": "AccessKey YOUR_ACCESS_KEY",
  "Content-Type": "application/json"
}
```

**Payload Mapping:**
```json
{
  "to": "{phone}",
  "type": "text",
  "content.text": "{message}"
}
```

### Example 3: Custom WhatsApp Business API

**API URL:**
```
https://your-whatsapp-server.com/api/v1/messages
```

**Headers:**
```json
{
  "X-API-Key": "your-api-key",
  "Content-Type": "application/json",
  "X-Client-Id": "prestashop-integration"
}
```

**Payload Mapping:**
```json
{
  "recipient": "{phone}",
  "message": "{message}",
  "type": "text"
}
```

### Example 4: WhatsApp Cloud API

**API URL:**
```
https://graph.facebook.com/v18.0/YOUR_PHONE_NUMBER_ID/messages
```

**Headers:**
```json
{
  "Authorization": "Bearer YOUR_ACCESS_TOKEN",
  "Content-Type": "application/json"
}
```

**Payload Mapping:**
```json
{
  "messaging_product": "whatsapp",
  "to": "{phone}",
  "type": "text",
  "text.body": "{message}"
}
```

## Message Template Examples

### Order Confirmed
```
🎉 Thank you {customer_name}!

Your order {order_reference} has been confirmed.

Order Details:
- Order ID: {order_id}
- Total: {order_total}
- Status: {order_status}

We're preparing your items and will notify you when they ship.

Questions? Reply to this message!

— {shop_name}
```

### Processing
```
Hi {customer_name} 👋

Good news! Your order {order_reference} is being prepared by our team.

We'll send you another message when it ships.

Thank you for your patience!

{shop_name}
```

### Shipped
```
📦 Your order is on its way!

Hello {customer_name},

Your order {order_reference} has been shipped!

You should receive it soon. We'll send a confirmation when it's delivered.

Track your package: [tracking link]

Thank you for choosing {shop_name}! 🙏
```

### Delivered
```
✅ Delivery Confirmed!

Hi {customer_name},

Your order {order_reference} has been delivered!

We hope you love your purchase. 

How was your experience? We'd love to hear from you!

Thank you for shopping with {shop_name}! ❤️
```

### Canceled
```
❌ Order Canceled

Hello {customer_name},

Your order {order_reference} has been canceled.

Order Details:
- Order ID: {order_id}
- Total: {order_total}

If you have any questions or this was a mistake, please contact us.

We're here to help!

{shop_name}
```

### Refunded
```
💰 Refund Processed

Hello {customer_name},

Your refund for order {order_reference} has been processed.

Refund Details:
- Amount: {order_total}
- Order ID: {order_id}

Please allow 3-5 business days for the refund to appear in your account.

Thank you for your understanding.

{shop_name}
```

### Payment Error
```
⚠️ Payment Issue

Hi {customer_name},

There was an issue processing payment for order {order_reference}.

Please:
1. Check your payment method
2. Try again in your account
3. Contact us if you need help

Order ID: {order_id}

{shop_name}
```

### Awaiting Payment
```
⏳ Payment Pending

Hello {customer_name},

We're waiting for payment for order {order_reference}.

Order Details:
- Order ID: {order_id}
- Total: {order_total}

Complete payment to process your order.

Questions? Contact us anytime!

{shop_name}
```

## Best Practices for Templates

### 1. Keep it Short
- WhatsApp is mobile-first
- Users prefer brief, scannable messages
- Aim for 2-4 sentences

### 2. Use Emojis Wisely
- 1-2 relevant emojis maximum
- Enhance meaning, don't distract
- Test across devices

### 3. Clear Call-to-Action
- Tell customers what to do next
- Provide links when helpful
- Make action obvious

### 4. Professional Tone
- Match your brand voice
- Be friendly but professional
- Avoid all caps

### 5. Personalization
- Always use {customer_name}
- Include order details
- Make it feel personal

### 6. Mobile Formatting
- Short paragraphs
- Line breaks for readability
- No complex formatting

### 7. Multilingual Considerations
- Keep templates translatable
- Avoid idioms
- Test in all languages

## Testing Configuration

### Test Message Template
```
🧪 TEST MESSAGE

Hello {customer_name},

This is a test notification for order {order_reference}.

Order ID: {order_id}
Status: {order_status}
Total: {order_total}

If you received this, WhatsApp notifications are working!

{shop_name}
```

### Testing Checklist
- [ ] Message received on WhatsApp
- [ ] All variables replaced correctly
- [ ] Formatting displays properly
- [ ] Emojis render correctly
- [ ] Links are clickable
- [ ] Timing is appropriate
- [ ] Logs show success

## Multistore Configuration

### Shop 1: Main Store
```
Default Template:
"Hi {customer_name}, your order {order_reference} from Main Store is now {order_status}."

Shipped Template:
"Your Main Store order {order_reference} has shipped! Track it here: [link]"
```

### Shop 2: Wholesale Division
```
Default Template:
"Dear {customer_name}, wholesale order {order_reference} status update: {order_status}."

Shipped Template:
"Wholesale order {order_reference} shipped via freight. ETA: 3-5 business days."
```

## Advanced Configurations

### With Order Tracking
```
Your order {order_reference} has shipped!

Track here: https://tracking.example.com/{order_id}

Expected delivery: 2-3 business days

{shop_name}
```

### With Customer Support
```
Your order {order_reference}: {order_status}

Questions? 
📞 Call: +1-800-SUPPORT
💬 Chat: https://support.example.com
📧 Email: help@example.com

{shop_name}
```

### With Promotional Content
```
Order {order_reference} delivered! 🎉

Enjoying your purchase? Get 10% off your next order with code: THANKYOU10

Valid for 30 days.

{shop_name}
```

## Compliance Templates

### GDPR Compliant
```
Hello {customer_name},

Order {order_reference} update: {order_status}

Unsubscribe from WhatsApp notifications:
[link to preferences]

{shop_name}
```

### With Privacy Notice
```
Your order {order_reference}: {order_status}

We sent this automated message based on your order activity. 
Privacy policy: [link]

{shop_name}
```
