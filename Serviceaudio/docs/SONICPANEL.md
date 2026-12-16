# SonicPanel Integration

## Connection format

The SonicPanel API host is configured using the host and port format.

The API path used by this integration is:

`/api/sonic_api.php`

The commonly configured SonicPanel API port is `2087`. Confirm the actual port
and network accessibility for the target server.

## Server configuration

Configure the SonicPanel server in the ClientFence server manager. The module
expects the server manager identifier to be `SonicPanel`.

## Package synchronization

The module can retrieve SonicPanel packages and expose them to the administrator
for product configuration and order workflows.

## Radio operations

The integration includes operations for radio status, statistics, playback,
start, stop and restart, plus AutoDJ start and stop.

The exact SonicPanel API operation names and request payloads are defined by
`Server/Manager/SonicPanel.php`. Do not infer or substitute undocumented
SonicPanel endpoints.

## Credentials

Treat API credentials and radio passwords as sensitive data. Do not include
real credentials in documentation, screenshots, logs or support tickets.

The initial radio password is shared by streaming authentication and SonicPanel
panel login. The client can change it from SonicPanel.
