# HiTechCloud Lưu trữ đám mây (S3, vStorage, NAS) cho HostBill

[English](README.md)

Module Hosting HostBill `hitechcloud_storage` kèm widget trang khách: bán lại dịch vụ **Lưu trữ đám mây (S3, vStorage, NAS)** của
HiTechCloud qua User API công khai của my.hitechcloud.vn. Cần plugin lõi
[hitechcloud-hostbill-core](https://github.com/hitechcloudvn/hitechcloud-hostbill-core) (thông tin đăng nhập, HTTP client dùng SDK PHP
chính thức, nhập sản phẩm, đồng bộ cron).

## Ánh xạ hàm

| Hàm HostBill | Việc xảy ra ở upstream |
|---|---|
| Create | `POST /order/{product}` (chu kỳ theo tài khoản, option map đã cấu hình), trả hoá đơn bằng số dư; mã dịch vụ upstream lưu ở chi tiết tài khoản "HiTechCloud service ID". Chạy lại sau khi thanh toán lỗi chỉ trả đúng hoá đơn cũ, không đặt đơn thứ hai |
| Suspend | User API không có tạm ngưng cho loại dịch vụ này: tạm ngưng chỉ ở HostBill và module ghi rõ điều đó vào ghi chú dịch vụ. |
| Unsuspend | Đảo lại việc tạm ngưng đã làm |
| Terminate | `POST /service/{id}/cancel`: gửi yêu cầu huỷ (cuối kỳ hoặc ngay, option "On terminate"), báo là đã gửi yêu cầu |
| Renewal | `POST /service/{id}/renew`, trả bằng số dư, khi HostBill gia hạn tài khoản |
| ChangePackage | Chỉ khi `GET /service/{id}/upgrade` có sản phẩm mới; nếu không thì báo lỗi rõ ràng |
| testConnection | `GET /details` bằng token của App connection |
| Trang khách | Widget "HiTechCloud" ở trang dịch vụ: thông tin upstream (không hiển thị bí mật) và các thao tác bên dưới, có kiểm security token của HostBill |

Muốn liên kết dịch vụ upstream có sẵn: gõ mã vào chi tiết tài khoản "HiTechCloud service ID".

## Thao tác dịch vụ

Thao tác chỉ hiện khi `GET /service/{id}/methods` của dịch vụ đó có route tương ứng.

| Khoá | Thao tác | Ai dùng | Route upstream |
|---|---|---|---|
| `show_credentials` | Hiện khoá S3 | khách | `GET /service/@id/s3/credentials` |
| `bucket_create` | Tạo bucket | khách | `POST /service/@id/s3/buckets` |
| `bucket_delete` | Xoá bucket (phải rỗng) | khách | `DELETE /service/@id/s3/buckets/@bucket` |
| `subuser_create` | Tạo sub-user | khách | `POST /service/@id/s3/subusers` |
| `subuser_delete` | Xoá sub-user | khách | `DELETE /service/@id/s3/subusers/@subuser` |
| `rotate_key` | Tạo lại khoá S3 | khách | `POST /service/@id/s3/key` |

## Cài đặt

1. Cài và cấu hình [hitechcloud-hostbill-core](https://github.com/hitechcloudvn/hitechcloud-hostbill-core) trước.
2. Giải nén `hitechcloud-hostbill-storage-<version>.zip` vào thư mục gốc HostBill (`includes/modules/Hosting/hitechcloud_storage`).
3. Settings → Modules → Hosting Modules → kích hoạt **hitechcloud_storage**.
4. Settings → Apps → thêm kết nối loại đó: hostname `api.hitechcloud.vn` hoặc
   `ote.hitechcloud.vn`, mật khẩu = token (để trống = token của plugin lõi). Bấm Test connection.
5. Extras → HiTechCloud Reseller → Import sản phẩm của nhóm này (nhận theo từ khoá: storage, lưu trữ, s3, nas, vstorage, object),
   hoặc tự tạo sản phẩm với module `hitechcloud_storage` và điền "Upstream product ID".

## Option sản phẩm

| Option | Ý nghĩa |
|---|---|
| Upstream product ID | Mã sản phẩm HiTechCloud |
| Billing cycle | `auto` = theo chu kỳ tài khoản, hoặc cố định chu kỳ upstream |
| On suspend | `local` hoặc `poweroff` (chỉ khi dịch vụ hỗ trợ) |
| On terminate | `end` hoặc `immediate` |
| Auto-pay upstream | Trả hoá đơn upstream bằng số dư |
| Client actions | Hiện thao tác cho khách |
| Option map | `tên option HostBill = mã custom field upstream`, mỗi dòng một cặp |

## Phát triển

`git clone https://github.com/hitechcloudvn/hitechcloud-hostbill-core core && composer install --working-dir=core`,
rồi chạy `core/includes/modules/Other/hitechcloud_reseller/vendor/bin/phpunit`.

## Giấy phép

MIT, xem [LICENSE](LICENSE).
