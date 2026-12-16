# Security Notes

## Authentication and ownership

Client API operations must verify that the requested service belongs to the
authenticated client. The implementation also checks the service/order state,
audio service type and SonicPanel manager compatibility.

## Secrets

SonicPanel server secrets are handled through the Servicehosting module's
`ServerSecrets` implementation. Serviceaudio must not duplicate this mechanism.

Never publish:

- SonicPanel API credentials
- ClientFence database credentials
- Radio passwords
- Session tokens
- Private server addresses or internal infrastructure details

## Password display

The service password is intentionally available to authorized administrators
and the owning client through the reveal/copy interface. The same initial
credential is used for streaming and SonicPanel panel login.

Access must remain restricted to the service owner and authorized
administrators.

## Deletion

Remote account deletion is an explicit order-deletion choice. The default
selection is enabled. Verify the remote deletion result and handle provider
errors safely.

## Logging

Avoid logging passwords, API keys, authorization headers or complete secret
payloads.
