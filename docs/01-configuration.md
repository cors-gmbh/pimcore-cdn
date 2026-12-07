# Configuration and providers

Pimcore selects the provider; this bundle holds the credentials and endpoints for each provider under `cors_cdn`.

## Environment variables read by Pimcore

These belong to Pimcore's CDN integration, not to this bundle. Listed here because every setup needs them.

| Variable | Purpose |
| --- | --- |
| `CDN_PROVIDER` | Purge client to use: `cloudflare`, `google`, `aws`, `azure` or `chain` (this bundle), `fastly` or `null` (Pimcore). |
| `CDN_BASE_URL` | Public CDN URL (scheme + host). Pimcore needs it to URL-purge original assets, which nginx serves from disk without cache tags. |
| `CDN_IMAGE_OPTIMIZER` | Image transform adapter: `cloudflare` (this bundle), `fastly` or `null` (Pimcore). |

Purges are dispatched to the Messenger transport `pimcore_cdn_purge` (failures go to `pimcore_cdn_purge_failed`).
Run a worker for it; without one nothing is purged. `bin/console pimcore:cdn:purge --asset <id>` /
`--config <thumbnail config>` purges by hand.

## Provider overview

| `CDN_PROVIDER` | Tag purge | URL purge | Image transform | Extra package |
| --- | --- | --- | --- | --- |
| `cloudflare` | yes | yes | `CDN_IMAGE_OPTIMIZER=cloudflare` | – |
| `google` | yes | yes | – | `google/auth` |
| `aws` | `#tag` items (needs `CacheTagConfig`) or tag-to-path mapping | yes | – | `aws/aws-sdk-php` |
| `azure` | tag-to-path mapping only | yes | – | – |
| `chain` | every provider in `chain.providers` | yes | – | – |

The `google` and `aws` purge clients are only registered when their package is installed. Without it, Pimcore logs
that the provider is not registered and falls back to its null client, so nothing is purged.

## Reference

`config/packages/cors_cdn.yaml` with all keys and their defaults. Every credential defaults to an environment
variable, so in most projects you only set the variables of the provider you use and need no YAML at all.

```yaml
cors_cdn:
    cloudflare:
        zone_id: '%env(CLOUDFLARE_ZONE_ID)%'
        api_token: '%env(CLOUDFLARE_API_TOKEN)%'
        api_base_url: 'https://api.cloudflare.com/client/v4'
    google:
        project: '%env(GOOGLE_CLOUD_PROJECT)%'
        url_map: '%env(GOOGLE_CDN_URL_MAP)%'
        api_base_url: 'https://compute.googleapis.com/compute/v1'
        max_tags_per_request: 100
    aws:
        distribution_id: '%env(AWS_CLOUDFRONT_DISTRIBUTION_ID)%'
        region: us-east-1
        tag_invalidation: true
    azure:
        resource_id: '%env(AZURE_FRONTDOOR_RESOURCE_ID)%'
        tenant_id: '%env(AZURE_TENANT_ID)%'
        client_id: '%env(AZURE_CLIENT_ID)%'
        client_secret: '%env(AZURE_CLIENT_SECRET)%'
        api_version: '2024-02-01'
        management_base_url: 'https://management.azure.com'
        login_base_url: 'https://login.microsoftonline.com'
    chain:
        providers: []
    path_only_purge:
        unmappable_tag_strategy: skip
```

| Key | Default | Description |
| --- | --- | --- |
| `cloudflare.zone_id` | `%env(CLOUDFLARE_ZONE_ID)%` | Zone to purge. |
| `cloudflare.api_token` | `%env(CLOUDFLARE_API_TOKEN)%` | API token, sent as bearer token. |
| `cloudflare.api_base_url` | `https://api.cloudflare.com/client/v4` | API endpoint. |
| `google.project` | `%env(GOOGLE_CLOUD_PROJECT)%` | Google Cloud project id. |
| `google.url_map` | `%env(GOOGLE_CDN_URL_MAP)%` | URL map of the load balancer that has Cloud CDN enabled. |
| `google.api_base_url` | `https://compute.googleapis.com/compute/v1` | Compute API endpoint. |
| `google.max_tags_per_request` | `100` | Cache tags per `invalidateCache` call (min. 1). Google documents no hard limit. |
| `aws.distribution_id` | `%env(AWS_CLOUDFRONT_DISTRIBUTION_ID)%` | CloudFront distribution id. |
| `aws.region` | `us-east-1` | SDK region. |
| `aws.tag_invalidation` | `true` | Send tags as `#tag` invalidation items. `false` maps tags to paths instead. |
| `azure.resource_id` | `%env(AZURE_FRONTDOOR_RESOURCE_ID)%` | ARM id of the Front Door endpoint: `/subscriptions/{sub}/resourceGroups/{rg}/providers/Microsoft.Cdn/profiles/{profile}/afdEndpoints/{endpoint}`. |
| `azure.tenant_id` | `%env(AZURE_TENANT_ID)%` | Entra ID tenant. |
| `azure.client_id` | `%env(AZURE_CLIENT_ID)%` | App registration (client credentials flow). |
| `azure.client_secret` | `%env(AZURE_CLIENT_SECRET)%` | Client secret of the app registration. |
| `azure.api_version` | `2024-02-01` | ARM API version of the purge call. |
| `azure.management_base_url` | `https://management.azure.com` | ARM endpoint; also used as token scope (`{url}/.default`). |
| `azure.login_base_url` | `https://login.microsoftonline.com` | Entra ID token endpoint. |
| `chain.providers` | `[]` | Providers purged by `CDN_PROVIDER=chain`, in order. `chain` itself is not allowed. |
| `path_only_purge.unmappable_tag_strategy` | `skip` | `skip` or `purge_all`, see [Tag-to-path mapping](#tag-to-path-mapping). |

## Cloudflare

Purges go to `POST /zones/{zone_id}/purge_cache`: tags as `tags` (100 per request), URLs as `files`. A response with
`success: false` is treated as a failure.

**Image transformations.** With `CDN_IMAGE_OPTIMIZER=cloudflare`, thumbnail URLs become
`{CDN_BASE_URL}/cdn-cgi/image/{options}/{path}`. Transformations must be enabled on the zone, and `CDN_BASE_URL`
must be set (otherwise building the URL throws). Pimcore's thumbnail settings map to Cloudflare options:

| Pimcore | Cloudflare option |
| --- | --- |
| crop rectangle | `trim.left`, `trim.top`, `trim.width`, `trim.height` |
| width / height | `width`, `height` |
| contain (`bounds`) | `fit=scale-down` |
| cover | `fit=cover` |
| resize with width and height | `fit=squeeze` (otherwise `scale-down`) |
| format | `format` (`jpg` becomes `jpeg`) |
| quality, DPR | `quality`, `dpr` |

## Google Cloud CDN

Purges call `POST /projects/{project}/global/urlMaps/{url_map}/invalidateCache`: tags as `cacheTags` (batched by
`max_tags_per_request`), URLs as `host` + `path` including the query string. The API answers with an asynchronous
operation; only the HTTP status is checked.

Authentication uses Application Default Credentials with the `https://www.googleapis.com/auth/compute` scope
(`GOOGLE_APPLICATION_CREDENTIALS`, Workload Identity, …). The service account needs the
`compute.urlMaps.invalidateCache` permission.

## AWS CloudFront

Purges are CloudFront invalidations created with the AWS SDK and its default credential chain (500 items per
invalidation). The credentials need `cloudfront:CreateInvalidation`.

- **Tags**: with `tag_invalidation: true` (default) each tag is sent as a `#tag` item. This requires a
  `CacheTagConfig` on the distribution with `HeaderName` set to `Cache-Tag`. Without it, set
  `tag_invalidation: false`; tags are then mapped to paths (see below).
- **URLs**: the path is invalidated with a trailing `*`, so cached query-string variants are purged as well.

## Azure Front Door

Purges call `POST {management_base_url}{resource_id}/purge?api-version={api_version}` with `contentPaths` (100 per
request) and, for URL purges, the URL's host in `domains`. The token comes from the Entra ID client credentials
flow and is cached per process.

Grant the app registration the *CDN Profile Contributor* role on the Front Door profile. Front Door has no cache
tags, so tag purges always go through the [tag-to-path mapping](#tag-to-path-mapping); URL purges ignore the query
string.

## Stacked CDNs (`chain`)

For two CDN layers, for example Cloudflare in front of Azure Front Door:

```dotenv
CDN_PROVIDER=chain
```

```yaml
cors_cdn:
    chain:
        providers: [azure, cloudflare]   # origin-side layer first
```

- Every purge goes to all listed providers in the listed order. List the layer closest to the origin first,
  otherwise the outer CDN can refetch the stale object from the inner one before that is purged.
- Any registered purge client works, including Pimcore's `fastly`. An unknown name fails at purge time.
- If one provider fails, the others still run; the first failure is re-thrown afterwards, so Messenger retries the
  message. Repeating the purge on the providers that already succeeded is harmless.
- An empty `chain.providers` with `CDN_PROVIDER=chain` fails every purge.

## Cache-Tag header

Pimcore writes `Cache-Tag` space-separated. Cloudflare, CloudFront and Cloud CDN read comma-separated tags, so the
bundle rewrites the header when `CDN_PROVIDER` is `cloudflare`, `google` or `aws`, or `chain` with one of them in
`chain.providers`. The listener runs on `kernel.response` at priority -10, after Pimcore's own listener.
`Surrogate-Key` is left untouched.

Tags must not contain whitespace; the Cloudflare and Google clients reject such tags.

## Tag-to-path mapping

Azure Front Door, and CloudFront with `tag_invalidation: false`, can only purge paths. Pimcore's tags are translated
to path patterns below the thumbnail prefix (`pimcore.assets.frontend_prefixes.thumbnail`):

| Pimcore tag | Path pattern |
| --- | --- |
| `asset-{id}` | `{prefix}{asset folder}/{id}/*` |
| `asset-{id}-thumb-{config}` | `{prefix}{asset folder}/{id}/image-thumb__{id}__{config}/*` and `…/video-thumb__{id}__{config}/*` |
| `thumb-{config}` | not mappable |
| `asset-path-{hash}` | not mappable (originals are purged by URL when `CDN_BASE_URL` is set) |

The asset folder is read from the database, so a tag of an asset that no longer exists is not mappable either.

`path_only_purge.unmappable_tag_strategy` decides what happens with unmappable tags:

- `skip` (default): they are logged as a warning and dropped. Thumbnails of a changed thumbnail configuration or a
  deleted asset then expire by TTL.
- `purge_all`: the whole purge is replaced by a single `/*` invalidation.

## Not yet verified against live APIs

- Cloudflare `trim.*` crop options in the image transform adapter.
- Google's maximum number of `cacheTags` per request and its invalidation rate limits.
- Whether Azure Front Door honours partial-folder wildcards such as `/folder/42/*` (documented is `/folder/*`). If
  not, `asset-{id}` purges on Azure need `purge_all`.
