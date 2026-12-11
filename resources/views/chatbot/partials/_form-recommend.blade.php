<form id="aiRecommendForm" novalidate>
    <input type="hidden" name="mode" value="recommend">

    <div style="display: flex; gap: 6px;">
        <div class="ai-form-group" style="flex: 2;">
            <label for="aiDemand" style="font-size: 11px;">Nhu cầu sử dụng:</label>
            <select id="aiDemand" name="need_type">
                <option value="Thời trang hàng ngày">Thời trang hàng ngày</option>
                <option value="Tập gym / Calisthenics">Tập gym / Calisthenics</option>
                <option value="Chạy bộ / Thể thao">Chạy bộ / Thể thao</option>
            </select>
        </div>

        <div class="ai-form-group" style="flex: 1;">
            <label for="aiGender" style="font-size: 11px;">Giới tính:</label>
            <select id="aiGender" name="gender">
                <option value="">Tất cả</option>
                <option value="male">Nam</option>
                <option value="female">Nữ</option>
                <option value="unisex">Unisex</option>
            </select>
        </div>
    </div>

    <div class="ai-form-group">
        <label for="aiFootLength" style="font-size: 11px;">Chiều dài chân (cm):</label>
        <input type="number" id="aiFootLength" name="foot_length_cm" placeholder="VD: 24.8" step="0.1" min="10" max="45" required>
    </div>

    <div class="ai-form-group">
        <label style="font-size: 11px;">Khoảng giá (VNĐ):</label>
        <div style="display: flex; gap: 6px;">
            <input type="number" id="aiPriceMin" name="price_min" placeholder="Từ: 1000000" min="0" step="10000">
            <input type="number" id="aiPriceMax" name="price_max" placeholder="Đến: 2000000" min="0" step="10000">
        </div>
    </div>

    <button type="submit" id="aiSubmitBtn" class="btn" style="width: 100%; margin: 8px 0 0 0; padding: 6px; font-size: 12px;">
        Gửi yêu cầu
    </button>
</form>