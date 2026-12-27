# HiTechCloud Cloud storage (S3, vStorage, NAS) for HostBill

[Tiếng Việt](README.vi.md)

HostBill Hosting module `hitechcloud_storage` with a client area widget: resell HiTechCloud
**Cloud storage (S3, vStorage, NAS)** services through the public User API of my.hitechcloud.vn. Needs the core plugin
[hitechcloud-hostbill-core](https://github.com/hitechcloudvn/hitechcloud-hostbill-core) (credentials, HTTP client on the official PHP
SDK, product import, cron sync).

## Function mapping

| HostBill function | What happens upstream |
|---|---|
| Create | `POST /order/{product}` (cycle from the account, configured option map), invoice paid from your credit; the upstream service ID is stored in the account detail "HiTechCloud service ID". A retry after a failed payment pays the same invoice, never orders twice |
| Suspend | The User API has no suspend for this service type: suspend is local only and the module says so in the service note. |
| Unsuspend | Reverses what suspend did |
| Terminate | `POST /service/{id}/cancel` — a cancellation request (end of period or immediate, product option "On terminate"), reported as a request |
| Renewal | `POST /service/{id}/renew`, paid from credit, when HostBill renews the account |
| ChangePackage | Only if `GET /service/{id}/upgrade` offers the new product; otherwise a clear error |
| testConnection | `GET /details` with the App connection token |
| Client area | Widget "HiTechCloud" on the service page: upstream details (secrets never shown) and the actions below, protected by the HostBill security token |

To link an existing upstream service, type its ID in the account detail "HiTechCloud service ID".

## Service actions

An action is shown only when `GET /service/{id}/methods` lists its route for that service.

| Key | Action | Who | Upstream route |
|---|---|---|---|
| `show_credentials` | Show S3 keys | client | `GET /service/@id/s3/credentials` |
| `bucket_create` | Create bucket | client | `POST /service/@id/s3/buckets` |
| `bucket_delete` | Delete bucket (must be empty) | client | `DELETE /service/@id/s3/buckets/@bucket` |
| `subuser_create` | Create sub-user | client | `POST /service/@id/s3/subusers` |
| `subuser_delete` | Delete sub-user | client | `DELETE /service/@id/s3/subusers/@subuser` |
| `rotate_key` | Rotate S3 key | client | `POST /service/@id/s3/key` |

## Installation

1. Install and configure [hitechcloud-hostbill-core](https://github.com/hitechcloudvn/hitechcloud-hostbill-core) first.
2. Unzip `hitechcloud-hostbill-storage-<version>.zip` into the HostBill root (`includes/modules/Hosting/hitechcloud_storage`).
3. Settings → Modules → Hosting Modules → activate **hitechcloud_storage**.
4. Settings → Apps → add a connection of that type: hostname `api.hitechcloud.vn` or
   `ote.hitechcloud.vn`, password = token (empty = token of the core plugin). Test connection.
5. Extras → HiTechCloud Reseller → Import products of this group (matched by: storage, lưu trữ, s3, nas, vstorage, object), or
   create a product with module `hitechcloud_storage` and fill "Upstream product ID".

## Product options

| Option | Meaning |
|---|---|
| Upstream product ID | HiTechCloud product ID |
| Billing cycle | `auto` = account cycle, or a fixed upstream cycle |
| On suspend | `local` or `poweroff` (only where the service supports it) |
| On terminate | `end` or `immediate` |
| Auto-pay upstream | Pay upstream invoices from your credit |
| Client actions | Show the actions to the client |
| Option map | `HostBill option name = upstream custom field ID`, one per line |

## Development

`git clone https://github.com/hitechcloudvn/hitechcloud-hostbill-core core && composer install --working-dir=core`,
then `core/includes/modules/Other/hitechcloud_reseller/vendor/bin/phpunit`.

## License

MIT, see [LICENSE](LICENSE).
