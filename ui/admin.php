<?php
// Loaded only through the authenticated Settings controller, never as a standalone page.
if (!class_exists('Settings_Vtiger_AutoMessage_View', false)) {
    http_response_code(403);
    exit;
}
?>
<link rel="stylesheet" href="layouts/v7/modules/Settings/Vtiger/resources/AutoMessage.css?v=15">
<section id="am-admin" class="am-admin" aria-labelledby="am-title">
    <div class="am-heading">
        <div><span class="am-eyebrow">CUSC CRM · ZALO</span><h2 id="am-title">Send Auto Message Zalo</h2>
            <p>Chọn liên hệ, chuẩn bị nội dung và kiểm tra từng tin trước khi gửi.</p></div>
        <span id="am-status" class="am-status">Đang kiểm tra cấu hình Zalo</span>
    </div>
    <div class="am-flow" aria-label="Quy trình gửi tin"><span><b>01</b> Chọn người nhận</span><span><b>02</b> Soạn nội dung</span><span><b>03</b> Xem trước và gửi</span></div>
    <div class="am-notice"><strong>Chọn kênh phù hợp</strong><span>OA dùng mẫu ZBS đã duyệt. Zalo cá nhân gửi qua tài khoản đã kết nối QR; người chưa kết bạn có thể bị Zalo từ chối. Một lần bấm có thể xếp hàng tối đa 100 người và xử lý lần lượt.</span></div>
    <div id="am-feedback" role="status" aria-live="polite" hidden></div>
    <div class="am-grid">
        <div class="am-card">
            <div class="am-card-title"><div class="am-section-heading"><span class="am-step">1</span><div><h3>Chọn người nhận</h3><p>Tìm và lọc liên hệ trong CRM</p></div></div><span id="am-count" class="am-count">0 / 100 đã chọn</span></div>
            <form id="am-filter" class="am-filter">
                <div class="am-quick-filters">
                    <div><label for="am-search">Tên hoặc số điện thoại</label><input id="am-search" type="search" maxlength="100" placeholder="Tìm liên hệ…" autocomplete="off"></div>
                    <div><label for="am-school">Trường THPT / Tổ chức</label><input id="am-school" type="search" maxlength="100" placeholder="Nhập tên trường…" autocomplete="off" list="am-school-values"><datalist id="am-school-values"></datalist></div>
                    <button type="submit" class="am-button am-primary am-search-submit">Tìm kiếm</button>
                </div>
                <details class="am-filter-details">
                    <summary><strong>Bộ lọc nâng cao</strong><span>Trạng thái, điều kiện và số điện thoại</span><i class="am-filter-chevron" aria-hidden="true"></i></summary>
                    <div class="am-filter-details-body">
                        <p class="am-help">Trường THPT được lọc theo Tổ chức liên kết với Contact; CRM chưa có trường THPT riêng.</p>
                        <label for="am-rule-logic">Kết hợp điều kiện</label>
                        <select id="am-rule-logic"><option value="all">Thỏa tất cả điều kiện</option><option value="any">Thỏa bất kỳ điều kiện nào</option></select>
                        <div id="am-rule-list" class="am-rule-list"></div>
                        <button id="am-add-rule" type="button" class="am-button">+ Thêm điều kiện lọc</button>
                        <p class="am-help">Chọn “Trạng thái khách hàng” trong danh sách trường để lọc trạng thái. Bấm vào ô giá trị hoặc nhập một phần tên để xem giá trị đang có trong CRM. Để trống giá trị nếu chỉ cần kiểm tra có dữ liệu. Tối đa 5 điều kiện.</p>
                        <label class="am-checkbox"><input id="am-phone-only" type="checkbox"> Chỉ hiện liên hệ có số điện thoại</label>
                    </div>
                </details>
                <div class="am-filter-actions"><button id="am-reset-filter" type="button" class="am-link">Xóa bộ lọc</button><div><button id="am-select-filtered" type="button" class="am-button">Chọn toàn bộ kết quả lọc</button><button id="am-check-filtered-duplicates" type="button" class="am-button">Kiểm tra số trùng</button></div></div>
            </form>
            <div id="am-filter-duplicate-results" class="am-duplicate-results" role="status" aria-live="polite" hidden></div>
            <button id="am-export-filtered-duplicates" type="button" class="am-button" hidden>Tải CSV kết quả kiểm tra</button>
            <div class="am-table-wrap"><table class="am-table"><thead><tr>
                <th><input id="am-select-page" type="checkbox" aria-label="Chọn tối đa 100 liên hệ qua tất cả các trang kết quả"></th>
                <th>Liên hệ</th><th>Điện thoại</th><th>Trạng thái</th><th>Trường THPT / Tổ chức</th><th>Gửi Zalo cá nhân</th>
            </tr></thead><tbody id="am-contacts"><tr><td colspan="6">Đang tải danh sách…</td></tr></tbody></table></div>
            <div class="am-pagination"><button id="am-prev" type="button" class="am-button" disabled>← Trước</button><span id="am-page">Trang 1</span><button id="am-next" type="button" class="am-button" disabled>Sau →</button></div>
            <p class="am-help">25 liên hệ mỗi trang. Ô chọn ở đầu bảng chọn tối đa 100 Contact qua các trang kết quả hiện tại; bỏ chọn ô này sẽ xóa toàn bộ lựa chọn. Cột Gửi Zalo cá nhân hiển thị kết quả lượt hiện tại hoặc chiến dịch gần nhất; “API tiếp nhận” chưa xác nhận tin đã đến điện thoại.</p>
        </div>
        <div class="am-card">
            <div class="am-card-title"><div class="am-section-heading"><span class="am-step">2</span><div><h3>Nội dung tin</h3><p>Chọn kênh và chuẩn bị tin nhắn</p></div></div></div>
            <label for="am-mode">Loại nội dung</label>
            <select id="am-mode"><option value="draft">Tự soạn bản nháp</option><option value="approved">Mẫu ZBS đã duyệt để gửi</option><option value="personal">Zalo cá nhân (thử nghiệm local)</option></select>
            <div id="am-draft-fields">
            <label for="am-template">Nội dung gợi ý</label>
            <select id="am-template"><option value="">Tự soạn nội dung</option><option value="registration">Xác nhận đăng ký</option><option value="care">Nhắc lịch chăm sóc</option><option value="event">Thông tin sự kiện</option></select>
            <label for="am-body">Nội dung</label>
            <textarea id="am-body" rows="8" maxlength="2000" placeholder="Xin chào {{full_name}}, …"></textarea>
            <div class="am-text-meta"><button type="button" id="am-insert-name" class="am-link">+ Chèn tên người nhận</button><span id="am-length">0 / 2.000</span></div>
            <p class="am-help">Các gợi ý là bản nháp nội dung. Kênh OA cần mẫu đã được Zalo duyệt; kênh cá nhân dùng nội dung này cho thử nghiệm local.</p>
            </div>
            <div id="am-personal-fields" hidden>
                <p class="am-help">Chọn trực tiếp Contact từ CRM; không cần đưa vào danh sách thử. Hệ thống kiểm tra số điện thoại, tài khoản Zalo tìm được, nội dung xem trước và kết quả gửi từng người.</p>
                <p id="am-personal-status" class="am-help">Chưa kiểm tra kết nối Zalo cá nhân.</p>
                <button id="am-personal-connect" type="button" class="am-button am-primary">Kết nối bằng QR</button>
                <button id="am-personal-refresh" type="button" class="am-button">Kiểm tra kết nối cá nhân</button>
                <button id="am-personal-disconnect" type="button" class="am-button" disabled>Ngắt kết nối trên máy này</button>
                <button id="am-personal-inbox-btn" type="button" class="am-button">Xem tin nhắn phản hồi (Inbox)</button>
                <p id="am-personal-qr-help" class="am-help" hidden>Quét mã này bằng ứng dụng Zalo trên điện thoại và xác nhận đăng nhập. Mã sẽ tự cập nhật khi hết hạn; không chia sẻ mã QR.</p>
                <img id="am-personal-qr" alt="Mã QR đăng nhập Zalo cá nhân" width="260" height="260" hidden>
                <div id="am-personal-inbox-results" class="am-duplicate-results" role="status" aria-live="polite" hidden></div>
                <button id="am-personal-friend-req" type="button" class="am-button" disabled>Chỉ gửi lời mời kết bạn</button>
                <button id="am-personal-friend-status" type="button" class="am-button" disabled>Kiểm tra lại quan hệ bạn bè</button>
                <p class="am-help">Nút này chỉ xử lý lời mời, không gửi tin nhắn. Muốn làm cả hai, tích tùy chọn bên dưới, bấm Xem trước, xác nhận rồi bấm Gửi qua Zalo cá nhân. Có thể chọn tối đa 100 Contact; lỗi của một người không dừng những người còn lại.</p>
                <div id="am-personal-friend-results" class="am-duplicate-results" role="status" aria-live="polite" hidden></div>
                <label class="am-checkbox"><input id="am-personal-auto-friend" type="checkbox"> Khi bấm gửi tin, thử mời kết bạn trước với người chưa là bạn bè.</label>
                <p class="am-help">Bước gửi tin vẫn được thử cho mọi Contact đã xem trước, kể cả khi bước kết bạn lỗi. Người chưa kết bạn chỉ có thể nhận nếu họ cho phép tin từ người lạ. Tin được xếp hàng và xử lý lần lượt; giữ trang mở để theo dõi.</p>
                <label class="am-checkbox"><input id="am-personal-stranger" type="checkbox" checked> Cho phép gửi tới người chưa kết bạn nếu tài khoản nhận mở tin nhắn từ người lạ.</label>
                <label class="am-checkbox"><input id="am-personal-confirm" type="checkbox"> Tôi đã kiểm tra danh sách người nhận và nội dung trước khi gửi.</label>
                <p class="am-help">Để bật nút gửi: chọn 1–100 Contact, nhập nội dung, bấm Xem trước rồi tích ô xác nhận này. Mỗi lần xem trước và xác nhận gửi là một lượt mới; cùng nội dung đã gửi trước đó có thể được gửi lại. Bridge phải đang kết nối và bật gửi local.</p>
            </div>
            <div id="am-approved-fields" hidden>
                <label for="am-approved-template">Mẫu ZBS gửi qua số điện thoại</label>
                <select id="am-approved-template"><option value="">Chọn mẫu đã duyệt</option></select>
                <p class="am-help">Mẫu hiện tại điền <code>student_name</code> bằng tên Contact. Bản xem trước hiển thị tham số gửi; nội dung đầy đủ xem trong ZBS Account.</p>
                <label class="am-checkbox"><input id="am-confirm" type="checkbox"> Tôi đã kiểm tra người nhận, mẫu tin và điều kiện gửi của từng người.</label>
            </div>
            <div class="am-card-title am-selected-heading"><h3>Người nhận đã chọn</h3><button id="am-unselect" type="button" class="am-link">Bỏ chọn tất cả</button></div>
            <ul id="am-selected" class="am-selected"><li>Chưa chọn liên hệ.</li></ul>
            <p id="am-duplicate-warning" class="am-feedback am-error" hidden></p>
            <button id="am-check-duplicates" type="button" class="am-button" disabled>Kiểm tra trùng số nhận trong danh sách</button>
            <button id="am-clean-phones" type="button" class="am-button" disabled>Bỏ số trùng, thiếu hoặc không hợp lệ trong danh sách đã chọn</button>
            <div id="am-duplicate-results" class="am-duplicate-results" role="status" aria-live="polite" hidden></div>
            <div id="am-removed-results" class="am-duplicate-results" role="status" aria-live="polite" hidden></div>
            <div class="am-actions"><button id="am-preview" type="button" class="am-button am-primary">Xem trước nội dung</button><button id="am-dry-run" type="button" class="am-button">Kiểm tra danh sách (Dry Run)</button><button id="am-save" type="button" class="am-button">Lưu bản nháp</button><button id="am-send" type="button" class="am-button am-primary" disabled>Gửi qua Zalo OA</button><button id="am-personal-send" type="button" class="am-button am-primary" hidden disabled>Gửi qua Zalo cá nhân</button><button id="am-personal-campaign" type="button" class="am-button" hidden disabled>Lưu chiến dịch Zalo cá nhân (tối đa 100)</button><button id="am-status-check" type="button" class="am-button" disabled>Kiểm tra đã nhận</button></div>
            <p class="am-help" id="am-draft-state">Bản nháp được lưu trong phiên đăng nhập trên trình duyệt này. Phiên hết hạn thì bản nháp có thể mất.</p>
            <button id="am-clear" type="button" class="am-link">Xóa bản nháp đã lưu</button>
        </div>
    </div>
    <section id="am-preview-panel" class="am-card am-preview-panel" hidden aria-labelledby="am-preview-title">
        <div class="am-card-title"><h3 id="am-preview-title">3. Xem trước nội dung</h3><span id="am-preview-state">Chưa gửi</span></div>
        <p class="am-help">Danh sách được kiểm tra lại từ database trước khi gửi. “API chấp nhận” chưa có nghĩa là người nhận đã thấy tin trên điện thoại.</p>
        <div id="am-preview-items" class="am-preview-items"></div>
        <div id="am-personal-batch-results" class="am-campaign-detail am-personal-results" aria-live="polite" hidden></div>
    </section>
    <section class="am-card am-preview-panel" aria-labelledby="am-campaign-title">
        <div class="am-card-title"><h3 id="am-campaign-title">4. Chiến dịch và kết quả</h3><button id="am-campaign-refresh" type="button" class="am-button">Tải lại lịch sử</button></div>
        <p class="am-help">Tạo chiến dịch sẽ chốt danh sách Contact, số điện thoại và trạng thái vào database; thao tác này không gửi Zalo. “API_ACCEPTED” chỉ xác nhận API tiếp nhận, chưa xác nhận tin đã đến điện thoại.</p>
        <label for="am-campaign-name">Tên chiến dịch</label>
        <div class="am-search-row"><input id="am-campaign-name" type="text" maxlength="150" placeholder="Ví dụ: Chăm sóc học viên tháng 10"><button id="am-campaign-create" type="button" class="am-button am-primary">Lưu chiến dịch nháp</button></div>
        <div id="am-campaign-list" class="am-campaign-list" aria-live="polite"></div>
        <div id="am-campaign-detail" class="am-campaign-detail" hidden></div>
        <button id="am-campaign-enqueue" type="button" class="am-button am-primary" hidden>Xếp hàng gửi ZBS thật</button>
        <button id="am-campaign-process" type="button" class="am-button am-primary" hidden>Tiếp tục gửi chiến dịch Zalo cá nhân</button>
        <button id="am-campaign-recover" type="button" class="am-button" hidden>Đối soát job bị kẹt sau 5 phút</button>
        <button id="am-campaign-pause" type="button" class="am-button" hidden>Tạm dừng</button>
        <button id="am-campaign-resume" type="button" class="am-button" hidden>Tiếp tục</button>
        <button id="am-campaign-cancel" type="button" class="am-button" hidden>Hủy các tin chưa gửi</button>
        <button id="am-campaign-export" type="button" class="am-button" hidden>Tải CSV chiến dịch</button>
    </section>
    <section class="am-card am-preview-panel" aria-labelledby="am-import-title">
        <div class="am-card-title"><h3 id="am-import-title">5. Kiểm tra CSV trước khi import Contact</h3><span>Chỉ đọc, không tạo dữ liệu</span></div>
        <p class="am-help">CSV UTF-8 cần cột <code>lastname</code> và <code>mobile</code> hoặc <code>phone</code>. Có thể thêm <code>firstname</code>, <code>cf_2050</code>, <code>cf_2052</code>, <code>accountname</code>. Tối đa 10 MB và 10.000 dòng.</p>
        <label for="am-import-csv">Chọn file CSV</label>
        <input id="am-import-csv" type="file" accept=".csv,text/csv">
        <button id="am-import-check" type="button" class="am-button">Kiểm tra trước khi import</button>
        <div id="am-import-results" class="am-duplicate-results" role="status" aria-live="polite" hidden></div>
        <p class="am-help">Báo cáo chỉ hiển thị số lượng và số dòng có vấn đề. Sau khi sửa CSV, dùng chức năng Import Contacts của CRM để nhập; thao tác kiểm tra này không tự import.</p>
    </section>
</section>
<script src="layouts/v7/modules/Settings/Vtiger/resources/AutoMessage.js?v=45" defer></script>
