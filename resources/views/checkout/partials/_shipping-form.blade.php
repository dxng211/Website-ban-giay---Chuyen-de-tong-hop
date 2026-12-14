<h3>Địa Chỉ Giao Hàng</h3>
<div style="margin-top: 15px;">
    <div class="form-group">
        <label for="recipient_name">Họ và tên người nhận *</label>
        <input type="text"
               id="recipient_name"
               name="recipient_name"
               value="{{ old('recipient_name', $user->full_name) }}"
               placeholder="Nhập họ và tên người nhận"
               required>
    </div>

    <div class="form-group">
        <label for="recipient_phone">Số điện thoại *</label>
        <input type="tel"
               id="recipient_phone"
               name="recipient_phone"
               value="{{ old('recipient_phone', $user->phone) }}"
               placeholder="Ví dụ: 0987654321"
               required>
    </div>

    <div class="form-group">
        <label for="shipping_address">Địa chỉ nhận hàng *</label>
        <input type="text"
               id="shipping_address"
               name="shipping_address"
               value="{{ old('shipping_address', $user->default_address) }}"
               placeholder="Số nhà, tên đường, quận/huyện, tỉnh/TP"
               required>
    </div>

    <div class="form-group" style="margin-bottom: 0;">
        <label for="note">Ghi chú đơn hàng (Tùy chọn)</label>
        <input type="text"
               id="note"
               name="note"
               value="{{ old('note') }}"
               placeholder="Ghi chú thêm cho người giao hàng...">
    </div>
</div>