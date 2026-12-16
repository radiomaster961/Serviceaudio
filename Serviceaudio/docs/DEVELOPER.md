# Developer Guide

## Module identity

- Module ID: serviceaudio
- Display name: Servicio de audio
- Version: 1.0.1
- Integration: SonicPanel

## Main structure

The module is organized around these components:

- `Service.php`: module lifecycle, installation, event handlers and widgets.
- `Server/Manager/SonicPanel.php`: SonicPanel server manager implementation.
- `Model/ServiceAudio.php`: audio service data model.
- `Api/Admin.php`: administrator-side API operations.
- `Api/Client.php`: client-side API operations.
- `manifest.json`: ClientFence module metadata.
- `icon.svg`: module icon.
- `templates/`: module administration, client and widget templates.

The exact file inventory in the release archive is authoritative.

## ClientFence integration points

### Admin order product widget

Event: `admin.order.new.product`  
Template: `mod_serviceaudio_order_product_import`

This integration allows an administrator to select a SonicPanel server, inspect
compatible packages and retrieve existing radios for import into an order.

The import workflow links an existing remote radio instead of creating another
one. It is intended to avoid duplicate selection and duplicate provisioning.

### Global order deletion option

Event: `admin.theme.footer.start`  
Template: `mod_serviceaudio_delete_remote_option_global`

The widget adds the remote-radio deletion option to the order deletion dialog.
The checkbox defaults to selected.

### Event listeners

The module exposes public methods in `Service.php` whose first parameter is
`ClientFence\Event`. ClientFence's Hook service discovers eligible public
methods when an extension is connected.

Relevant handlers:

- `onAfterAdminInvoicePaymentReceived`
- `onBeforeAdminOrderActivate`
- `onBeforeAdminOrderDelete`

The Hook service uses reflection to identify public methods with the expected
event parameter and registers listeners through its extension hook mechanism.

Do not manually insert duplicate hook records unless the ClientFence lifecycle
specifically requires it.

## Lifecycle

The module installation routine creates the `service_audio` table if it does
not already exist. It also checks for selected columns and adds missing
connection-related columns where necessary.

The module's `upgrade()` method is currently empty.

No confirmed `uninstall()` method or automatic table-drop behavior is included.
Do not add destructive uninstall behavior without verifying ClientFence's
extension lifecycle and the intended data-retention policy.

## Optional icon integration

The module contains an integration routine for the client order list icon.
It targets:

`modules/Order/templates/client/mod_order_list.html.twig`

The module install() routine invokes this integration. The routine creates a
timestamped backup before modifying the template and injects the audio service
icon sprite.

This is a ClientFence core module template modification. It is not inherently
update-proof. Verify that the target installation permits the write and test
the client order list after installation and after core updates.

## Servicehosting dependency

The model relies on Servicehosting server data and its secret-handling class:

`ClientFence\Mod\Servicehosting\ServerSecrets`

The dependency must be available and enabled. Do not copy the class into
Serviceaudio or implement a parallel secret-storage mechanism.
