# Serviceaudio for ClientFence

Version: 1.0.1  
Module ID: serviceaudio  
Provider integration: SonicPanel

## Overview

Serviceaudio integrates SonicPanel audio streaming services into ClientFence.
It provides product configuration, remote account provisioning, existing-radio
import, service management, client access to connection information, and
streaming control features.

The module is designed as a ClientFence extension. It does not require direct
modification of ClientFence core PHP files for its event listeners and widgets.
The optional radio list icon integration must be verified on a clean installation
because it modifies a ClientFence Order client template.

## Main capabilities

- Configure SonicPanel servers and retrieve available packages.
- Associate ClientFence commercial products with SonicPanel packages.
- Configure plan name, listeners, bitrate, AutoDJ and storage.
- Import and link an existing SonicPanel radio during admin order creation.
- Provision a new SonicPanel radio when a new audio service is activated.
- Suspend, reactivate, cancel and delete audio services.
- Change a service package and streaming/panel password.
- Send connection information to the client by email.
- Display connection details in the admin and client areas.
- Reveal and copy the service password.
- View status, live statistics and playback information.
- Start, stop and restart radio operations.
- Start and stop AutoDJ.
- Choose whether deletion of a ClientFence order also deletes its remote radio.

## Client area

The client manager provides five sections:

1. Connection
2. Statistics
3. Status
4. AutoDJ
5. Playback

Statistics use a 15-second cache.

## Password behavior

The initial SonicPanel password is used both for streaming authentication and
for logging in to SonicPanel. It is one credential, not two independent
passwords. The client may change it from SonicPanel.

## Dependencies

The module uses the Servicehosting module's server model and secret-handling
service. Servicehosting must be installed and enabled.

Serviceaudio does not duplicate or replace Servicehosting's ServerSecrets
implementation.

## Installation

1. Back up the target ClientFence installation and database.
2. Confirm that Servicehosting is installed and enabled.
3. Upload the Serviceaudio module directory using the ClientFence module
   installation procedure.
4. Activate Serviceaudio from the administration area.
5. Configure a SonicPanel server and verify its connection.
6. Retrieve the real SonicPanel packages.
7. Associate a ClientFence audio product with the intended SonicPanel package.
8. Place a test order and verify provisioning and client access.

The clean-install procedure must be completed on a separate test installation
before production deployment.

## Deletion behavior

The order deletion confirmation includes an option to delete the remote
SonicPanel radio. The checkbox is selected by default.

- Selected: delete the local order/service and request deletion of the remote
  SonicPanel radio.
- Unselected: delete the local order/service while preserving the remote radio.

This setting concerns deletion of an individual order. It is not the same as
uninstalling the Serviceaudio module.

## Important limitations

- A complete clean-install and uninstall test is still required.
- The module currently has no confirmed uninstall routine that drops its table.
- The optional radio list icon integration modifies a ClientFence Order Twig
  template and must be checked after installation and after core updates.
- Do not assume that module removal deletes remote SonicPanel accounts.
- Do not assume SSO support; SSO is not part of this integration.

See the `docs/` directory for developer, API, workflow, security and testing
documentation.
