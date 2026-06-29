# Smart Property Widget - Laravel Dashboard

## Project Overview
Multi-tenant SaaS platform for managing property widget clients. Provides admin dashboard for client management, subscription handling, and widget customization.

## Tech Stack
- **Framework**: Laravel 10+
- **Database**: MySQL
- **Frontend**: Blade templates, Bootstrap 5
- **API**: RESTful JSON APIs

## Key Features

### Client Management
- Widget client CRUD operations
- Subscription management (active, grace, expired, manual, internal)
- Admin override for subscriptions
- License key generation and validation

### Display Preferences
- **Location Grouping**: Custom location groups with feed location mappings
- **Property Type Grouping**: Custom property type groups
- **Feature Grouping**: Custom feature groups
- Sort order, visibility, and custom naming for all item types

### Widget Proxy API
Endpoints at `/api/v1/widget/`:
- `GET /locations?domain={domain}` - Returns locations with custom grouping/preferences
- `GET /property-types?domain={domain}` - Returns property types with preferences
- `GET /features?domain={domain}` - Returns features with preferences
- `GET|POST /properties?domain={domain}` - Proxies property search/detail (Resales via spw-transform, CRM direct)
- `GET /labels?domain={domain}` - Returns merged labels, config, feature toggles

### Dual Client Types
- **CRM/Odoo clients**: Use `api_url` + `api_key`. Dashboard calls CRM API directly.
- **Resales Online clients**: Use `resales_client_id` + `resales_api_key` (encrypted). Data flows through spw-transform microservice at `api.smartpropertywidget.com`.
- Detection: `$client->resales_client_id && $client->resales_api_key`
- Resales data flow: Widget → api-proxy.php → Dashboard → spw-transform → Resales V6 API
- spw-transform gets credentials via `/internal/client-resales-config?domain=...`

## Important Files

### Controllers
- `app/Http/Controllers/Admin/WidgetClientController.php` - Client management
- `app/Http/Controllers/Admin/LocationGroupingController.php` - Location grouping
- `app/Http/Controllers/Admin/PropertyTypeGroupingController.php` - Property type grouping
- `app/Http/Controllers/Admin/FeatureGroupingController.php` - Feature grouping
- `app/Http/Controllers/Api/WidgetProxyController.php` - Widget API proxy

### Services
- `app/Services/WidgetSubscriptionService.php` - Subscription checks
- `app/Services/LocationGroupingService.php` - Location grouping logic
- `app/Services/PropertyTypeGroupingService.php` - Property type grouping logic
- `app/Services/FeatureGroupingService.php` - Feature grouping logic

### Models
- `app/Models/Client.php` - Main client model
- `app/Models/ClientDisplayPreference.php` - Sort order, visibility, custom names
- `app/Models/ClientCustomLocationGroup.php` - Custom location groups
- `app/Models/ClientCustomPropertyTypeGroup.php` - Custom property type groups
- `app/Models/ClientCustomFeatureGroup.php` - Custom feature groups
- `app/Models/ClientLocationMapping.php` - Location to group mappings
- `app/Models/ClientPropertyTypeMapping.php` - Property type to group mappings
- `app/Models/ClientFeatureMapping.php` - Feature to group mappings

## Database Tables

### Core
- `clients` - Client accounts with API credentials, subscription status
- `client_display_preferences` - Sort order, visibility per item type

### Custom Grouping
- `client_custom_location_groups` - Custom location groups
- `client_location_mappings` - Feed location to group mappings
- `client_custom_property_type_groups` - Custom property type groups
- `client_property_type_mappings` - Feed type to group mappings
- `client_custom_feature_groups` - Custom feature groups
- `client_feature_mappings` - Feed feature to group mappings

### Client Flags
```php
$client->custom_location_grouping_enabled      // boolean
$client->custom_property_type_grouping_enabled // boolean
$client->custom_feature_grouping_enabled       // boolean
```

## API Flow

### CRM Clients
1. Widget JS → `api-proxy.php?_endpoint=v1/property&_domain={domain}`
2. Proxy routes to dashboard API: `/api/v1/widget/{endpoint}?domain={domain}`
3. Dashboard fetches from CRM API, applies display preferences, returns sorted data
4. If dashboard fails → falls through to direct CRM call (backwards compatible)

### Resales Clients
1. Widget JS → `api-proxy.php?_endpoint=v1/property&_domain={domain}`
2. Proxy routes to dashboard API: `/api/v1/widget/properties?domain={domain}`
3. Dashboard detects Resales client → forwards to `api.smartpropertywidget.com` (spw-transform)
4. spw-transform calls Resales V6 API (SearchProperties, LocationsTypes, etc.)

### api-proxy.php Routing
Dashboard-routed: `v1/property`, `v2/location`, `v1/location`, `v1/property_types`, `v1/property_features`, `v1/widget/labels`, `v1/plugin_labels`
CRM-direct fallback: `v1/search_location`, `v1/relevant_location`

## Deployment

### Migrations on Shared Hosting
Create PHP scripts in `public/` folder:
```php
// public/deploy-xyz.php
$SECRET_TOKEN = 'your_token';
if ($_GET['token'] !== $SECRET_TOKEN) die('Access denied');
// Run artisan commands...
```

### Cache Clear
```bash
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan cache:clear
```

## Recent Changes

### April 2026 — Resales Online Integration
- Added `GET|POST /api/v1/widget/properties` endpoint to proxy property search/detail
- `WidgetProxyController`: `properties()`, `proxyPropertyResales()`, `proxyPropertyCrm()` methods
- `api-proxy.php`: routing block for `v1/property` through dashboard (falls through to CRM on failure)
- `WidgetClientController`: `checkConnection()` and `testResales()` handle Resales clients (uses `SearchProperties` not broken `LocationsTypes`)
- Fixed embed code URLs from non-existent `cdn.smartpropertywidget.com` to `smartpropertywidget.com/spw/dist/realtysoft.js`
- Fixed currency converter CORS: Frankfurter API moved from `api.frankfurter.app` to `api.frankfurter.dev/v1/`
- Fixed pagination CSS: added `Paginator::useBootstrapFive()` in `AppServiceProvider`
- Per-client `access-token` header for Nginx `underscores_in_headers off` (cristihomes.com)

### March 2026 — Custom Grouping
- New controllers, services, models for property type and feature grouping
- Same functionality as location grouping
- Routes added to `routes/web.php`
- Added `isRootItem()` helper to handle `parent_id: false` from CRM
- Removed unreliable "Widget: Not detected" status check

## Deployment Notes

- **Always clear Laravel route cache** after deploying new/changed routes: `php artisan route:clear`
- Production uses route caching — new routes are invisible until cache is cleared
- Troubleshooting log: `E:\SPM\RealtysoftV3\TROUBLESHOOTING.md`

## Notes

- CRM API returns `parent_id: false` for root items (not null or 0)
- Display preferences use string item_ids
- Sort order is per-parent-group (hierarchical), not global
- Resales V6 `LocationsTypes` endpoint intermittently returns 502 (CloudFront Lambda error on Resales' side)
- Resales V6 `SearchProperties` is stable — used for connection testing with `p_PageSize=1`
- Server IP 77.68.115.185 must be whitelisted in Resales back office
- Currency converter uses Frankfurter API at `api.frankfurter.dev/v1/latest` (moved from `api.frankfurter.app` April 2026)
