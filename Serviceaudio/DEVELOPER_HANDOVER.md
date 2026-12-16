# Serviceaudio for ClientFence
## Developer Handover
### Version 1.0.1

## 1. Project Overview

Serviceaudio is an extension module for ClientFence that provides audio
streaming service management through SonicPanel.

The integration uses ClientFence, Servicehosting and the SonicPanel API.

This document describes the module architecture, implemented features,
installation behavior, workflows, permissions, data handling and areas
recommended for technical review.

The module is intended to be reviewed and maintained by a developer
familiar with ClientFence extensions and SonicPanel integrations.

## 2. Dependencies and Integration

The module integrates with:

- ClientFence: customer accounts, orders, services, administration and email.
- Servicehosting: hosting server and package configuration.
- SonicPanel: remote audio streaming account management and API operations.

The SonicPanel manager is identified as SonicPanel.

The API endpoint used by the integration is:

/api/sonic_api.php

The default API port documented for configuration is 8080.
The actual server configuration must use the port configured in the
corresponding hosting environment.

Remote credentials are handled through ClientFence ServerSecrets::open
where applicable. The module does not introduce a separate credential
encryption mechanism.

## 3. Installation and Activation

The module is installed as a ClientFence extension under:

modules/Serviceaudio/

The main entry point is:

Service.php

The service model is loaded from:

Model/ServiceAudio.php

During installation, the module performs its integration setup, including:

- installAudioListIconIntegration()
- installAudioManageHeaderIconIntegration()
- installOrderImportIntegration()

These integrations provide the audio service icon in the customer service
list, the service management header, and the administrator order creation
workflow.

Installation must be performed with filesystem permissions that allow
ClientFence to update the relevant theme and module templates.

## 4. Service Configuration

The administrator configures the audio service using the hosting server
and package configuration available in ClientFence.

The module supports:

- SonicPanel server selection.
- Package and plan selection.
- Retrieval of available SonicPanel packages.
- Retrieval of radios associated with the configured server.
- Mapping of commercial ClientFence products to SonicPanel packages.
- Import of existing radios when creating an order.

The commercial product and the remote SonicPanel package are separate
concepts. Their mapping must be configured correctly.

## 5. Administrator Features

The administrator interface provides the following operations:

- View service connection information.
- View streaming account information.
- Retrieve available servers.
- Retrieve available plans and packages.
- Retrieve the radio structure from SonicPanel.
- Change a customer's streaming plan.
- Save a streaming password.
- Change the SonicPanel panel login password.
- Send connection information to the customer.
- View streaming statistics and status.
- View playback information.
- Start, stop or restart a radio where supported by the remote API.
- Start or stop AutoDJ where supported by the remote API.

The module exposes administrative API operations including:

- server_get_pairs
- plans_get_pairs
- packages_get_pairs
- radios_get_structure
- change_plan
- save_stream_password
- change_panel_password
- send_connection_data

Remote operations depend on the availability and permissions of the
configured SonicPanel API.

## 6. Customer Interface

The customer service management page provides the following sections:

### Connection

Displays the customer's streaming connection information, including
the streaming address and relevant access information.

### Statistics

Displays available streaming statistics.

The statistics interface uses a 15-second cache to avoid unnecessary
repeated requests.

### Status

Displays the current service status and information returned by
SonicPanel.

### AutoDJ

Displays the AutoDJ information available through the integration.

### Playback

Displays the playback information returned by SonicPanel.

The customer interface is intended to display service information.
Administrative radio and AutoDJ control operations remain in the
administrator workflow unless explicitly implemented otherwise.

## 7. Credential Handling

The module distinguishes between two credentials:

- stream_password: the customer's streaming password.
- panel_password: the password used to log in to the SonicPanel panel.

These values must not be treated as interchangeable after they have
been changed independently.

When SonicPanel initially provisions an account, the generated
streaming password and panel login password may initially be identical.

If the customer later changes the SonicPanel panel password, that does
not mean the streaming password has changed.

The customer-facing service interface must continue to display
stream_password as the streaming password.

The administrator operation save_stream_password updates the streaming
password. The administrator operation change_panel_password handles
the panel password change and stores the corresponding panel credential.

The customer-facing display must never substitute panel_password for
stream_password.

The connection email must not expose the SonicPanel server administrator
credential.

The developer should review all email templates and credential labels
to ensure that the streaming password and panel login password are
described accurately.

## 8. Order Creation and Radio Import

The module integrates into the ClientFence administrator order creation
workflow.

The integration is intended to appear when an administrator creates
a new order or adds another product to an order.

The relevant widget templates are:

- mod_serviceaudio_order_product_import
- mod_serviceaudio_delete_remote_option

The importer allows the administrator to select the configured
SonicPanel server and import an existing radio.

The radio list must include all radios returned by the selected
SonicPanel server, not only radios associated with the currently
selected commercial plan.

When the selected audio product changes, the importer must clear
the previous server and radio selection and load the appropriate
configuration for the new product.

The importer must not show the generic "Already set up" option for
audio products.

Duplicate radio assignment must be prevented.

The product import workflow must preserve the selected product and
server relationship.

## 9. Service Icons and Theme Integration

The module integrates the radio-tower icon in two locations:

1. The customer's service list.
2. The service management page header.

The intended icon is:

radio-tower

The customer service list integration must remain enabled.
The management header integration must also remain enabled.

The relevant ClientFence templates include:

- Order/templates/client/mod_order_list.html.twig
- themes/palisade/html/mod_order_manage.html.twig

The integration must preserve the default icons and behavior for
non-audio services.

The installation process must handle template permissions correctly
and report a meaningful error if a required template cannot be updated.

## 10. Service Deletion

The module provides an option to control remote SonicPanel account
deletion when a ClientFence service is deleted.

The remote deletion checkbox is enabled by default.

When enabled, the module requests deletion of the remote radio account
as part of the service deletion workflow.

When disabled, the local ClientFence service is deleted without
requesting deletion of the remote SonicPanel radio.

The administrator must be able to choose the appropriate behavior
before confirming the deletion.

## 11. Database

The module uses the service_audio table.

The table stores the audio service configuration and account metadata,
including fields related to:

- SonicPanel package.
- Commercial package.
- Plan metadata.
- Account information.
- Stream URL.
- Streaming password.
- Panel login password.

The installer includes logic to add missing streaming-related columns
to an existing installation.

Database changes should remain compatible with existing ClientFence
service records.

Developers should review schema changes before deploying an update
to a production environment.

## 12. Permissions

The module uses the following ClientFence permissions:

- manage_settings
- manage_accounts
- view_servers

Administrative operations must verify the appropriate permissions
before exposing or executing sensitive actions.

## 13. Email Templates

The module includes:

- mod_serviceaudio_activated.html.twig
- mod_serviceaudio_connection_data.html.twig

The activation and connection emails must provide the customer with
the correct streaming connection information.

The SonicPanel server administrator password must never be included
in customer emails.

Credential labels must clearly distinguish the streaming password
from the SonicPanel panel login password.

## 14. Source Code Structure

Main files include:

- Service.php
- Model/ServiceAudio.php
- Server/Manager/SonicPanel.php
- Api/Admin.php
- Api/Client.php
- manifest.json

Templates are organized under:

- templates/admin/
- templates/admin/widgets/
- templates/client/
- templates/email/

Additional technical documentation is available under docs/.

## 15. Security Considerations

Developers should verify:

- Permission checks for every administrative operation.
- Validation of API parameters.
- Safe handling of remote API responses.
- Protection of server credentials.
- Separation of streaming and panel login passwords.
- No exposure of server administrator credentials in customer pages
  or email messages.
- Safe handling of errors and logging.
- Compatibility with ClientFence security conventions.

The module must not log plaintext credentials.

## 16. Functional Testing Performed

The module has been installed and functionally tested in a separate
ClientFence test installation.

The reported tests include:

- Module installation.
- Activation and integration setup.
- Customer service list icon.
- Service management header icon.
- Administrator order creation integration.
- Audio product selection.
- SonicPanel radio import.
- Service suspension.
- Service reactivation.
- Remote deletion enabled.
- Local-only deletion when remote deletion is disabled.

These tests describe the reported test environment and should not be
interpreted as a guarantee of compatibility with every ClientFence,
PHP, theme or SonicPanel version.

## 17. Recommended Developer Review

The receiving developer should review:

- Compatibility with the target ClientFence release.
- SonicPanel API response handling and error conditions.
- Credential synchronization and customer-facing labels.
- Installation behavior on a clean system.
- Theme integration and filesystem permissions.
- Database upgrade behavior.
- Service deletion and remote account cleanup.
- Email template accuracy.
- Security and permission enforcement.
- Compatibility with future ClientFence and PHP versions.

Unverified behavior should be tested before production deployment.

## 18. Future Improvements

Potential future work includes:

- Additional automated integration tests.
- More detailed API error reporting.
- Improved synchronization of independently changed credentials.
- Additional localization.
- Compatibility testing against newer ClientFence releases.
- Automated verification of theme integration.
- Additional monitoring of remote SonicPanel operations.

## 19. Delivery Notes

This document is intended as a technical handover for the developer
receiving the Serviceaudio 1.0.1 module.

The original release package should be preserved unchanged.

Any code changes, compatibility fixes or future enhancements should
be made in a development copy and tested before production deployment.

End of document.
