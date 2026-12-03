# Phase 0 — khảo sát nguồn và ranh giới dữ liệu

Ngày 08/10/2026. Repository `D:/PROJECT/cusc` là Vtiger 8.4.0 (`vtigerversion.php`), Composer yêu cầu PHP >=8.1; máy local có PHP 8.2.12 và ionCube 15.5.1. Entry point `index.php`, cron `vtigercron.php`, module chuẩn tại `modules/`, event manager `include/events/VTEventsManager.inc`. Module WSAPP đăng ký `vtiger.entity.aftersave` qua `registerHandler`; do đó hook có thể triển khai về sau nhưng hiện chưa đăng ký. CRM có Contacts, Accounts, Workflow và SMSNotifier; không chỉnh logic của chúng.

`automessage/` ban đầu chỉ chứa `prompt.md` và `Zalo_Data.txt`. Tệp Zalo_Data tồn tại, có chuỗi giống số điện thoại; nguồn gốc và sự đồng ý chưa xác minh nên xếp **needs_review**. Không sử dụng làm fixture, không đưa giá trị vào tài liệu/log. File được ignore ở `automessage/.gitignore`.

Git đã có thay đổi từ trước tại cấu hình, log, vendor và database dump; package này không sửa các file đó. Tất cả mã mới chỉ nằm trong `automessage/`, ngoại trừ không có file nào. Không truy vấn dữ liệu khách hàng trong lượt triển khai này.

Ranh giới: `SyntheticCrmAdapter` chỉ đọc JSON fixture; `JsonOutbox` chỉ ghi `automessage/runtime/outbox.json`; `MockZaloProvider` không có network. Không có migration hay seeding vào DB CRM. Khi cần tích hợp Vtiger thật, phải tách nhánh thử nghiệm, xác định quyền field theo Role/Profile, có consent/UID hợp lệ và bảo vệ transaction/idempotency trước khi đăng ký event handler.
