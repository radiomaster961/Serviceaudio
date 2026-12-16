# API Reference

This document lists the module API method names and their intended functional
areas. Exact request parameters, response fields and authorization behavior
must be taken from the corresponding PHP method implementations.

## Administrator API

| Method | Purpose |
|---|---|
| `server_get_pairs` | Retrieve configured SonicPanel server choices. |
| `plans_get_pairs` | Retrieve plan choices for administration. |
| `packages_get_pairs` | Retrieve SonicPanel package choices. |
| `change_plan` | Change the remote service package. |
| `send_connection_data` | Send service connection details by email. |
| `save_stream_password` | Save the service streaming password. |
| `change_panel_password` | Change the SonicPanel account password. |
| `radios_get_structure` | Retrieve radio structure information. |
| `radios_get_status` | Retrieve radio status. |
| `radios_get_stats` | Retrieve live radio statistics. |
| `radios_get_playback` | Retrieve playback information. |
| `radios_start` | Start a radio. |
| `radios_stop` | Stop a radio. |
| `radios_restart` | Restart a radio. |
| `autodj_start` | Start AutoDJ. |
| `autodj_stop` | Stop AutoDJ. |

## Client API

| Method | Purpose |
|---|---|
| `get_login_url` | Retrieve the supported SonicPanel login URL information. |
| `get_stats` | Retrieve service statistics. |
| `get_status` | Retrieve service status. |
| `get_playback` | Retrieve playback information. |

## Authorization expectations

Client-facing operations must be restricted to the authenticated client's own
audio service. The implementation checks order ownership, active service state,
audio service type and SonicPanel manager compatibility.

Do not expose administrator credentials or server API secrets in client
responses.

## Caching

The client statistics view uses a 15-second cache. This is a UI/API behavior
and should be preserved unless a deliberate performance change is made.
