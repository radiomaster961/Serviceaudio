# Workflows

## Product configuration

1. Configure a SonicPanel server.
2. Retrieve the packages available on that server.
3. Create or edit a ClientFence audio product.
4. Select the SonicPanel package corresponding to the commercial plan.
5. Configure the commercial plan name, listeners, bitrate, AutoDJ and storage.

The commercial plan name and the remote SonicPanel package are related but are
not necessarily the same label.

## Existing radio import

1. An administrator adds an audio product to an order.
2. The import widget allows selection of the SonicPanel server.
3. Compatible packages and existing radios are retrieved.
4. The administrator selects an existing radio.
5. The selected radio is verified and linked to the ClientFence service.
6. The workflow avoids selecting a radio already linked to a service or
   selecting the same radio twice in the same order.

Importing an existing radio is distinct from provisioning a new radio.

## New radio provisioning

When a new audio service is activated through the supported order workflow,
Serviceaudio requests creation of a remote SonicPanel radio using the
configured server and package.

The production environment has previously been used to verify the normal
provisioning workflow. A fresh installation test is still required.

## Service lifecycle

Supported management operations include:

- Activate/provision
- Suspend
- Reactivate
- Change package
- Change password
- Send connection information
- Cancel/delete
- Start, stop and restart radio
- Start and stop AutoDJ

Actual remote success depends on SonicPanel availability and API permissions.

## Order deletion

The deletion dialog includes a checkbox that is selected by default.

Selected means the remote SonicPanel radio should also be deleted.
Unselected means only the local ClientFence order/service is deleted and the
remote radio is retained.

This option is not a module uninstall setting.
