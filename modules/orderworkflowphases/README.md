# Order Workflow Phases - PrestaShop Module

A PrestaShop module that adds advanced workflow phase management to the order lifecycle.

## Features

- **8 Default Workflow Phases**: Order Received, Processing, Quality Check, Packing, Shipped, Delivered, Cancelled, Refunded
- **Transition Rules**: Define allowed transitions between phases
- **Role-Based Permissions**: Control which employees can change order states per phase
- **Audit Log**: Full history of all phase transitions
- **Progress Bar**: Visual order progress in back-office and front-office
- **Customer View**: Customers can see their order's current phase

## Requirements

- PrestaShop 1.7.x / 8.x
- PHP 7.4+

## Installation

1. Copy the `orderworkflowphases` folder to `modules/`
2. Install from Back Office > Modules > Module Manager
3. Configure phases and transitions in the module settings

## Configuration

| Setting | Description |
|---------|-------------|
| Enforce Workflow | Block invalid state transitions |
| Enforce Permissions | Check employee phase access |
| Log Denied | Log rejected transition attempts |
| Show Progress Bar | Display phase timeline in order view |
| Enable Customer View | Show phases to customers |
| Enable Notifications | Send notifications on phase change |

## Architecture

```
orderworkflowphases/
├── classes/           # Core classes (OrderWorkflowEngine, etc.)
├── config/            # Module configuration
├── controllers/       # Admin & front controllers
├── sql/               # Database install/uninstall scripts
├── src/               # PSR-4 autoloaded classes
├── translations/      # Translation files
├── upgrade/           # Upgrade scripts
└── views/             # Templates and assets
```

## License

Proprietary - All rights reserved.
