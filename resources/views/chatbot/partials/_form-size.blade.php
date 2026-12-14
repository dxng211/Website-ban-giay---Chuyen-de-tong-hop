<form id="aiSizeForm" novalidate>
    <input type="hidden" name="mode" value="size">
    <input type="hidden" name="product_id" value="{{ $product->id }}">

    <div class="ai-form-group">
        <label for="aiFootLengthSize" style="font-size: 11px;">Chiều dài chân của bạn (cm):</label>
        <input type="number" id="aiFootLengthSize" name="foot_length_cm" placeholder="VD: 24.8" step="0.1" min="10" max="45" required>
    </div>

    <button type="submit" id="aiSubmitBtn" class="btn" style="width: 100%; margin: 10px 0 0 0; padding: 6px; font-size: 12px;">
        Hỏi size phù hợp
    </button>
</form>