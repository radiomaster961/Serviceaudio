# Test Plan

## Test environment

Use a new subdomain, a fresh ClientFence installation and a separate database.
Do not use the production database or production module directory.

Confirm that Servicehosting is installed and enabled before testing Serviceaudio.

## Installation checks

- Upload and activate the module.
- Confirm the module appears in the administration extension list.
- Confirm the `service_audio` table is created.
- Confirm the expected columns and indexes exist.
- Confirm the SonicPanel manager is selectable.
- Confirm the server connection can be tested.
- Confirm packages can be retrieved.
- Confirm no PHP fatal errors or missing class errors occur.

## Product and order checks

- Configure an audio product and SonicPanel package.
- Create an order for a new radio.
- Verify remote provisioning.
- Verify service data is stored and displayed.
- Import an existing radio and verify it is linked rather than duplicated.
- Verify duplicate radio selection is prevented.

## Lifecycle checks

- Activate a service.
- Suspend it.
- Reactivate it.
- Change its package.
- Change its password.
- Send connection information by email.
- Start and stop the radio.
- Restart the radio.
- Start and stop AutoDJ.
- View status, statistics and playback.

## Client area checks

- Verify only the owning client can access the service.
- Verify the five client tabs render.
- Verify connection details and password reveal/copy.
- Verify statistics caching behavior.
- Verify status, AutoDJ and playback views.

## Deletion checks

Test both checkbox states:

1. Checked: local order/service deletion and remote SonicPanel deletion.
2. Unchecked: local order/service deletion while retaining the remote radio.

Verify actual provider state after each test.

## Uninstall checks

Do not assume that uninstalling the module removes its table or remote radios.
Record ClientFence's actual behavior when the extension is deactivated and
removed. Confirm whether module data remains and whether reinstallation works.

Do not introduce a DROP TABLE routine until data-retention behavior has been
explicitly decided and tested.

## Release acceptance

A release must not be described as clean-install or uninstall tested until the
above tests have been completed on the separate test installation.
