@extends('layouts.admin')

@section('title', 'Sản phẩm - Admin')
@section('page-title', 'Quản Lý Sản Phẩm & Tồn Kho')

@section('content')
@php
    $items = $products ?? collect();
    $categoryList = collect($categories ?? []);
    $currentKeyword = (string) request('keyword', request('q', request('search', '')));
    $currentCategory = (string) request('category_id', request('category', ''));
    $currentStatus = (string) request('status', '');
@endphp

<div class="card">
    <form method="GET" action="{{ route('admin.products.index') }}" class="bar" id="productFilterForm">
        <input type="text" name="keyword" id="productSearchInput" value="{{ $currentKeyword }}" placeholder="Tìm theo tên / mã SKU...">

        <select name="category_id" onchange="this.form.submit()">
            <option value="">Tất cả danh mục</option>
            @foreach ($categoryList as $cat)
                <option value="{{ $cat->id }}" {{ $currentCategory === (string) $cat->id ? 'selected' : '' }}>
                    {{ $cat->name }}
                </option>
            @endforeach
        </select>

        <select name="status" onchange="this.form.submit()">
            <option value="" {{ $currentStatus === '' || $currentStatus === 'active' ? 'selected' : '' }}>Đang hiển thị</option>
            <option value="deleted" {{ in_array($currentStatus, ['deleted', 'hidden', 'inactive'], true) ? 'selected' : '' }}>Đã ẩn</option>
        </select>

        <span class="sp"></span>
        <button type="button" class="btn" onclick="openForm()"><i class="fa fa-plus"></i> Thêm sản phẩm</button>
    </form>

    <div class="wrap">
        <table id="tb">
            <tr>
                <th>Sản phẩm</th>
                <th>Danh mục</th>
                <th>Giá</th>
                <th class="r">Tổng tồn</th>
                <th class="r">Đã bán</th>
                <th>Trạng thái</th>
                <th>Thao tác</th>
            </tr>
            @forelse ($items as $product)
                @php
                    $firstImg = is_iterable($product->images ?? null) ? collect($product->images)->first() : null;
                    $thumb = optional($firstImg)->url ?? asset('images/product-11.jpg');

                    $sku = $product->sku ?? ('SP-' . $product->id);
                    $rawGender = $product->gender ?? '';
                    $genderText = $rawGender instanceof \BackedEnum ? (string) $rawGender->value : (string) $rawGender;
                    $genderLabel = match (strtolower(trim($genderText))) {
                        'male' => 'Nam',
                        'female' => 'Nữ',
                        'unisex' => 'Unisex',
                        default => '',
                    };
                    $subLine = trim($sku . ($genderLabel !== '' ? ' · ' . $genderLabel : ''));
                    $categoryName = optional($product->category)->name ?? '—';

                    $basePrice = (int) ($product->base_price ?? 0);
                    $salePrice = $product->sale_price !== null ? (int) $product->sale_price : null;
                    $hasDiscount = $salePrice !== null && $salePrice > 0 && $salePrice < $basePrice;
                    $displayPrice = $hasDiscount ? $salePrice : $basePrice;

                    $variantsCol = collect($product->variants ?? []);
                    $totalStock = (int) $variantsCol->sum('stock_quantity');
                    $soldCount = (int) ($product->sold_count ?? 0);
                    $isActive = (bool) $product->is_active && ! method_exists($product, 'trashed') ? true : ((bool) $product->is_active && ! $product->trashed());

                    $productPayload = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'category_id' => $product->category_id,
                        'gender' => $genderText ?: 'unisex',
                        'base_price' => $basePrice,
                        'sale_price' => $salePrice,
                        'description' => $product->description ?? '',
                        'is_active' => (bool) $product->is_active,
                        'update_url' => route('admin.products.update', $product->id),
                        'stock_url' => route('admin.products.stock', $product->id),
                        'images' => collect($product->images ?? [])->sortBy('sort_order')->values()->map(fn ($img) => $img->url)->all(),
                        'variants' => $variantsCol->map(fn ($v) => [
                            'id' => $v->id,
                            'size' => $v->size,
                            'sku' => $v->variant_sku,
                            'stock_quantity' => (int) $v->stock_quantity,
                        ])->values()->all(),
                    ];
                @endphp
                <tr>
                    <td>
                        <img src="{{ $thumb }}" alt="{{ $product->name }}">
                        <b>{{ $product->name }}</b><br>
                        <span class="hint">{{ $subLine }}</span>
                    </td>
                    <td>{{ $categoryName }}</td>
                    <td>
                        <span class="price">{{ number_format($displayPrice, 0, ',', '.') }}₫</span>
                        @if ($hasDiscount)
                            <span class="old">{{ number_format($basePrice, 0, ',', '.') }}₫</span>
                        @endif
                    </td>
                    <td class="r">{{ $totalStock }}</td>
                    <td class="r">{{ $soldCount }}</td>
                    <td>
                        @if (! $isActive)
                            <span class="badge cancelled">Đã ẩn</span>
                        @elseif ($totalStock <= 0)
                            <span class="badge locked">Hết hàng</span>
                        @else
                            <span class="badge on-s">Hiển thị</span>
                        @endif
                    </td>
                    <td>
                        <button type="button" class="btn sm" onclick='openForm(@json($productPayload))'>Sửa</button>
                        <button type="button" class="btn sm dark" onclick='openStock(@json($productPayload))'>Tồn kho</button>
                        @if (! (method_exists($product, 'trashed') && $product->trashed()))
                            <form method="POST" action="{{ route('admin.products.close', $product->id) }}" class="inline-form" onsubmit="return confirm('Bạn có chắc chắn muốn ẩn/xóa sản phẩm này?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn sm gray">Xóa</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#999">Chưa có sản phẩm nào.</td></tr>
            @endforelse
        </table>
    </div>

    @if (method_exists($items, 'links'))
        <div class="pagination-box">{{ $items->withQueryString()->links() }}</div>
    @endif
</div>

<div class="modal" id="fm">
    <div class="mc" style="max-width:760px">
        <span class="x" onclick="closeM('fm')">&times;</span>
        <h3 id="ft">Thêm sản phẩm mới</h3>
        <form id="pf" method="POST" action="{{ route('admin.products.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="_method" id="pm" value="POST" disabled>

            <div class="row2">
                <div class="fg">
                    <label>Tên sản phẩm *</label>
                    <input type="text" name="name" id="fn" required>
                </div>
                <div class="fg">
                    <label>Mã SKU *</label>
                    <input type="text" name="sku" id="fs_sku" required>
                </div>
            </div>

            <div class="row2">
                <div class="fg">
                    <label>Danh mục *</label>
                    <select name="category_id" id="cat" onchange="gd()" required>
                        @foreach ($categoryList as $cat)
                            @php
                                $catGroup = $cat->group_type instanceof \BackedEnum ? $cat->group_type->value : (string) $cat->group_type;
                            @endphp
                            <option value="{{ $cat->id }}" data-group="{{ $catGroup }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fg" id="gdw">
                    <label>Giới tính (chỉ giày)</label>
                    <select name="gender" id="fgd">
                        <option value="male">Nam</option>
                        <option value="female">Nữ</option>
                        <option value="unisex">Unisex</option>
                    </select>
                </div>
            </div>

            <div class="row2">
                <div class="fg">
                    <label>Giá gốc (₫) *</label>
                    <input type="number" name="price" id="fpr" min="0" required>
                </div>
                <div class="fg">
                    <label>Giá sau giảm (để trống = không giảm)</label>
                    <input type="number" name="sale_price" id="fsp" min="0">
                </div>
            </div>

            <div class="fg">
                <label>Mô tả</label>
                <textarea name="description" id="fde" rows="3"></textarea>
            </div>

            <div class="fg">
                <label>Hình ảnh sản phẩm (tối đa 5 ảnh)</label>
                <div class="ups" id="ups"></div>
            </div>

            <div class="fg">
                <div style="margin-bottom:4px;font-weight:500">
                    Biến thể Size &amp; tồn kho
                    <label class="sw">
                        <input type="checkbox" name="has_sizes" value="1" id="hs" checked onchange="tg()">
                        <span></span>
                    </label>
                    <span class="hint" id="hsl">Sản phẩm có size</span>
                </div>
                <div id="sz">
                    <div id="vs"></div>
                    <button type="button" class="btn sm dark" onclick="addV()">+ Thêm size</button>
                </div>
                <div id="nsz" style="display:none">
                    <input type="number" name="stock_quantity" min="0" value="0" id="nq" placeholder="Tồn kho">
                </div>
            </div>

            <div class="fg">
                <label><input type="checkbox" name="is_active" value="1" id="fia" checked style="width:auto"> Đang hiển thị</label>
            </div>

            <button type="submit" class="btn">Lưu thay đổi</button>
        </form>
    </div>
</div>

<div class="modal" id="sm">
    <div class="mc">
        <span class="x" onclick="closeM('sm')">&times;</span>
        <h3 id="st">Cập nhật tồn kho</h3>
        <form id="sf" method="POST" action="">
            @csrf
            @method('PATCH')
            <div class="wrap">
                <table>
                    <thead>
                        <tr><th>Size</th><th>Mã biến thể</th><th style="width:110px">Tồn kho</th></tr>
                    </thead>
                    <tbody id="sb"></tbody>
                </table>
            </div>
            <br>
            <button type="submit" class="btn">Cập nhật</button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const input = $('productSearchInput');
        const form = $('productFilterForm');
        if (!input || !form) return;

        if (sessionStorage.getItem('admin_products_focus_search') === '1') {
            sessionStorage.removeItem('admin_products_focus_search');
            input.focus();
            const len = input.value.length;
            input.setSelectionRange(len, len);
        }

        let timer = null;
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                sessionStorage.setItem('admin_products_focus_search', '1');
                form.submit();
            }, 400);
        });
    })();

    const storeProductUrl = @json(route('admin.products.store'));

    function escAttr(v) {
        return String(v ?? '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function tg() {
        const o = $('hs').checked;
        $('sz').style.display = o ? 'block' : 'none';
        $('nsz').style.display = o ? 'none' : 'block';
        $('hsl').textContent = o ? 'Sản phẩm có size' : 'Không có size';
    }

    function initUps(existingUrls = []) {
        $('ups').innerHTML = [0, 1, 2, 3, 4].map(i => {
            const url = existingUrls[i] || '';
            const inputName = i === 0 ? 'image' : 'images[]';
            const placeholder = i === 0 ? '<i class="fa fa-cloud-upload"></i>Ảnh chính (Lớn nhất)' : '+';
            const imgTag = url ? `<img src="${escAttr(url)}">` : '';
            return `<label class="up ${i ? '' : 'big'} ${url ? 'has' : ''}">${imgTag}${placeholder}<input type="file" name="${inputName}" accept="image/*" onchange="pv(this)"><span class="rm" onclick="rmI(event,this)">&times;</span></label>`;
        }).join('');
    }

    function pv(i) {
        const f = i.files[0];
        if (!f) return;
        const r = new FileReader(), l = i.parentNode;
        r.onload = e => {
            const o = l.querySelector('img');
            if (o) o.remove();
            l.insertAdjacentHTML('afterbegin', `<img src="${e.target.result}">`);
            l.classList.add('has');
        };
        r.readAsDataURL(f);
    }

    function rmI(e, x) {
        e.preventDefault();
        e.stopPropagation();
        const l = x.parentNode;
        const img = l.querySelector('img');
        if (img) img.remove();
        l.querySelector('input').value = '';
        l.classList.remove('has');
    }

    function gd() {
        const sel = $('cat');
        const opt = sel.options[sel.selectedIndex];
        const isShoe = opt && opt.dataset.group === 'shoe';
        $('gdw').style.display = isShoe ? 'block' : 'none';
        $('fgd').disabled = !isShoe;
    }

    function reindexVariants() {
        [...$('vs').querySelectorAll('.vr')].forEach((row, idx) => {
            const inputs = row.querySelectorAll('input');
            if (inputs[0]) inputs[0].name = `variants[${idx}][size]`;
            if (inputs[1]) inputs[1].name = `variants[${idx}][sku]`;
            if (inputs[2]) inputs[2].name = `variants[${idx}][stock_quantity]`;
        });
    }

    function addV(s = '', k = '', q = 1) {
        const idx = $('vs').querySelectorAll('.vr').length;
        $('vs').insertAdjacentHTML('beforeend',
            `<div class="vr">
                <input type="text" name="variants[${idx}][size]" placeholder="Size (39, M, 120cm…)" value="${escAttr(s)}">
                <input type="text" name="variants[${idx}][sku]" placeholder="Mã biến thể" value="${escAttr(k)}">
                <input type="number" name="variants[${idx}][stock_quantity]" min="0" value="${Number(q ?? 0)}">
                <button type="button" class="btn sm gray" onclick="this.parentNode.remove();reindexVariants()">×</button>
            </div>`
        );
    }

    function openForm(product = null) {
        const form = $('pf');
        const methodInput = $('pm');
        $('vs').innerHTML = '';

        if (product) {
            $('ft').textContent = 'Sửa sản phẩm';
            form.action = product.update_url;
            methodInput.disabled = false;
            methodInput.value = 'PUT';

            $('fn').value = product.name || '';
            $('fs_sku').value = product.sku || '';
            $('cat').value = String(product.category_id || '');
            $('fgd').value = product.gender || 'unisex';
            $('fpr').value = product.base_price ?? 0;
            $('fsp').value = product.sale_price ?? '';
            $('fde').value = product.description || '';
            $('fia').checked = Boolean(product.is_active);

            const variants = Array.isArray(product.variants) ? product.variants : [];
            const isDefaultOnly = variants.length === 1 && variants[0].size === 'Mặc định';

            if (isDefaultOnly) {
                $('hs').checked = false;
                $('nq').value = variants[0].stock_quantity ?? 0;
            } else {
                $('hs').checked = true;
                if (variants.length > 0) {
                    variants.forEach(v => addV(v.size, v.sku, v.stock_quantity));
                } else {
                    addV();
                }
            }
            initUps(product.images || []);
        } else {
            $('ft').textContent = 'Thêm sản phẩm mới';
            form.action = storeProductUrl;
            methodInput.disabled = true;
            methodInput.value = 'POST';

            $('fn').value = '';
            $('fs_sku').value = '';
            if ($('cat').options.length > 0) $('cat').selectedIndex = 0;
            $('fgd').value = 'unisex';
            $('fpr').value = '';
            $('fsp').value = '';
            $('fde').value = '';
            $('fia').checked = true;
            $('hs').checked = true;
            $('nq').value = 0;
            addV();
            initUps([]);
        }

        tg();
        gd();
        openM('fm');
    }

    function openStock(product) {
        $('st').textContent = 'Cập nhật tồn kho: ' + (product.name || '');
        $('sf').action = product.stock_url;
        const variants = Array.isArray(product.variants) ? product.variants : [];
        $('sb').innerHTML = variants.length
            ? variants.map(v =>
                `<tr>
                    <td>${escAttr(v.size)}</td>
                    <td>${escAttr(v.sku || '—')}</td>
                    <td><input type="number" name="stocks[${Number(v.id)}]" min="0" value="${Number(v.stock_quantity ?? 0)}" required></td>
                </tr>`
            ).join('')
            : '<tr><td colspan="3" style="text-align:center;color:#999">Sản phẩm chưa có biến thể size.</td></tr>';
        openM('sm');
    }
</script>
@endpush
