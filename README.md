# EduPlugin independent process

EduPlugin is deployed as an independent PHP process. Core does not start,
stop, restart, supervise, or health-check this process.

## Registration and endpoint publication

1. Configure CORE_API_BASE_URL, PLUGIN_CORE_PUBLIC_KEY, and
   PLUGIN_IDENTITY_FILE in the plugin process environment.
2. Run php bin/register.php. The request remains pending until a Core
   administrator approves the registration and requested scopes.
3. Deploy this application behind an HTTPS web server and PHP-FPM. The public
   document root is this repository's public/ directory.
4. Set PLUGIN_PUBLIC_BASE_URL to the HTTPS origin and run
   php bin/publish-runtime-metadata.php. This signs and publishes the
   namespace and endpoint in the Core registration record.
5. An administrator must separately enable the plugin in Core.

The process does not become enabled merely because it starts or publishes an
endpoint. Core dispatches only when the registration is enabled and the
requested scope is approved.

## Delegated HTTP API

- POST /api/v1/core/shortcodes/render
- POST /api/v1/core/filters/apply

Core sends a short-lived one-time user delegation bearer. The plugin verifies
it by calling Core's signed introspection API through the shared SDK. The
plugin checks the exact namespace, expiry, and required scope before invoking
a handler. The sdk-status shortcode is a transport smoke test; business
shortcodes and filters must be implemented as plugin-owned handlers before
production activation.

## Environment

- CORE_API_BASE_URL: Core HTTPS origin.
- PLUGIN_CORE_PUBLIC_KEY: pinned Core Ed25519 public key.
- PLUGIN_IDENTITY_FILE: private plugin identity state file.
- PLUGIN_PUBLIC_BASE_URL: this plugin's HTTPS origin.
- PLUGIN_VERSION: published plugin version.
- PLUGIN_OPERATOR: registration operator label.
- PLUGIN_DEPLOYMENT_TYPE: local or remote.

Keep the identity file private and back it up securely. Do not copy it into
Core or another plugin. Use a dedicated OS account and keep secrets outside
the public document root.
