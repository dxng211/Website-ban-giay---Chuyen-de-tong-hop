@extends('layouts.admin')

@section('title', 'Danh mục & Size - Admin')
@section('page-title', 'Danh Mục & Bảng Size')

@section('content')
@php
    $categoryItems = $categories ?? collect();
    $chartGroups = $groups ?? collect();
    $currentGroup = $selectedGroup ?? $chartGroups->first();
    $selectedKey = (string) ($selectedKey ?? data_get($currentGroup, 'chart_key', ''));
    $chartTitle = (string) data_get($currentGroup, 'chart_name', '');
    $col1Label = (string) data_get($currentGroup, 'size_column_label', 'Size');
    $col2Label = (string) data_get($currentGroup, 'reference_column_label', 'Chiều dài / Ghi chú');
    $sizeRows = data_get($currentGroup, 'rows', []);
@endphp

<div class="grid2" style="align-items:start">
    <div class="card">
        <div class="bar">
            <h3 style="margin:0">Danh mục</h3>
            <span class="sp"></span>
            <button type="button" class="btn sm" onclick="editCat()">+ Thêm</button>
        </div>
        <div class="wrap">
            <table>
                <thead>
                    <tr>
                        <th>Tên</th>
                        <th>Nhóm</th>
                        <th>Slug</th>
                        <th>Nhóm bảng size</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="ct">
                    @forelse ($categoryItems as $cat)
                        @php
                            $groupText = $cat->group_type instanceof \BackedEnum ? $cat->group_type->value : (string) $cat->group_type;
                            $sizeChartKey = (string) ($cat->size_chart_key ?? '');
                            $catPayload = [
                                'id' => $cat->id,
                                'name' => $cat->name,
                                'group_type' => $groupText,
                                'slug' => $cat->slug,
                                'size_chart_key' => $sizeChartKey,
                                'update_url' => route('admin.categories.update', $cat->id),
                            ];
                        @endphp
                        <tr>
                            <td>{{ $cat->name }}</td>
                            <td>{{ $groupText }}</td>
                            <td>{{ $cat->slug }}</td>
                            <td>{{ $sizeChartKey !== '' ? $sizeChartKey : '—' }}</td>
                            <td>
                                <button type="button" class="btn sm" onclick='editCat(@json($catPayload))'>Sửa</button>
                                <form method="POST" action="{{ route('admin.categories.destroy', $cat->id) }}" class="inline-form" onsubmit="return confirm('Xóa danh mục này?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn sm gray">Xóa</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" style="text-align:center;color:#999">Chưa có danh mục nào.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="bar">
            <h3 style="margin:0">Bảng quy đổi size</h3>
            <span class="sp"></span>
            <button type="button" class="btn sm" onclick="openM('gm')">+ Nhóm mới</button>
        </div>

        <form id="sizeChartForm" method="POST" action="{{ $selectedKey !== '' ? route('admin.size-charts.update', $selectedKey) : '#' }}">
            @csrf
            @method('PUT')

            <div class="fg">
                <label>Nhóm bảng size (chart_key)</label>
                <select id="gs" name="chart_key" onchange="window.location.href='{{ route('admin.categories.index') }}?chart_key='+encodeURIComponent(this.value)">
                    @foreach ($chartGroups as $grp)
                        @php $k = (string) data_get($grp, 'chart_key', ''); @endphp
                        <option value="{{ $k }}" {{ $selectedKey === $k ? 'selected' : '' }}>{{ $k }}</option>
                    @endforeach
                </select>
            </div>
            <div class="fg">
                <label>Tên bảng (hiển thị trên pop-up)</label>
                <input id="gn" name="chart_name" value="{{ $chartTitle }}">
            </div>
            <div class="row2">
                <div class="fg"><label>Tên cột 1</label><input id="gl1" name="size_column_label" value="{{ $col1Label }}"></div>
                <div class="fg"><label>Tên cột 2 (ý nghĩa quy đổi)</label><input id="gl2" name="reference_column_label" value="{{ $col2Label }}"></div>
            </div>
            <div class="wrap">
                <table>
                    <thead>
                        <tr><th id="h1">{{ $col1Label }}</th><th id="h2">{{ $col2Label }}</th><th style="width:70px">Thứ tự</th><th></th></tr>
                    </thead>
                    <tbody id="sc">
                        @foreach ($sizeRows as $i => $row)
                            <tr>
                                <td><input name="rows[{{ $i }}][size_label]" value="{{ data_get($row, 'size', data_get($row, 'size_label', '')) }}" oninput="prev()"></td>
                                <td><input name="rows[{{ $i }}][reference_value]" value="{{ data_get($row, 'range', data_get($row, 'reference_value', '')) }}" oninput="prev()"></td>
                                <td><input type="number" name="rows[{{ $i }}][sort_order]" value="{{ data_get($row, 'sort', data_get($row, 'sort_order', $i + 1)) }}" oninput="prev()"></td>
                                <td><button type="button" class="btn sm gray" onclick="this.closest('tr').remove();prev()">×</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <br>
            <button type="button" class="btn sm dark" onclick="addR()">+ Thêm dòng</button>
            <button type="submit" class="btn sm">Lưu nhóm &amp; bảng</button>
        </form>
    </div>
</div>

<div class="card">
    <h3>Xem trước pop-up trên website</h3>
    <table id="pv"></table>
</div>

<div class="modal" id="cm">
    <div class="mc" style="max-width:440px">
        <span class="x" onclick="closeM('cm')">&times;</span>
        <h3 id="cmt">Danh mục</h3>
        <form id="cf" method="POST" action="{{ route('admin.categories.store') }}">
            @csrf
            <input type="hidden" name="_method" id="cm_method" value="POST" disabled>
            <div class="fg">
                <label>Tên *</label>
                <input id="cn" name="name" required>
            </div>
            <div class="fg">
                <label>Nhóm *</label>
                <select id="cg" name="group_type">
                    <option value="shoe">Giày (shoe)</option>
                    <option value="accessory">Phụ kiện (accessory)</option>
                </select>
            </div>
            <div class="fg">
                <label>Slug *</label>
                <input id="cs" name="slug" required>
            </div>
            <div class="fg">
                <label>Nhóm bảng size</label>
                <select id="ck" name="size_chart_key">
                    <option value="">— Không cần bảng size —</option>
                    @foreach ($chartGroups as $grp)
                        @php $k = (string) data_get($grp, 'chart_key', ''); @endphp
                        <option value="{{ $k }}">{{ $k }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn">Lưu</button>
        </form>
    </div>
</div>

<div class="modal" id="gm">
    <div class="mc" style="max-width:440px">
        <span class="x" onclick="closeM('gm')">&times;</span>
        <h3>Tạo nhóm bảng size</h3>
        <form method="POST" action="{{ route('admin.size-charts.store') }}">
            @csrf
            <div class="fg">
                <label>Mã nhóm (chart_key) *</label>
                <input id="nk" name="chart_key" placeholder="vd: sock_vn" pattern="[a-z0-9_]+" required>
            </div>
            <div class="fg">
                <label>Tên bảng *</label>
                <input id="nn" name="chart_name" placeholder="Bảng hướng dẫn chọn size tất" required>
            </div>
            <div class="row2">
                <div class="fg"><label>Tên cột 1 *</label><input id="n1" name="size_column_label" placeholder="Size" required></div>
                <div class="fg"><label>Tên cột 2 *</label><input id="n2" name="reference_column_label" placeholder="Size giày tương ứng" required></div>
            </div>
            <button type="submit" class="btn">Tạo nhóm</button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const storeCategoryUrl = @json(route('admin.categories.store'));

    function editCat(cat = null) {
        const form = $('cf');
        const methodInput = $('cm_method');
        if (cat) {
            $('cmt').textContent = 'Sửa danh mục';
            form.action = cat.update_url;
            methodInput.disabled = false;
            methodInput.value = 'PUT';
            $('cn').value = cat.name || '';
            $('cg').value = cat.group_type || 'shoe';
            $('cs').value = cat.slug || '';
            $('ck').value = cat.size_chart_key || '';
        } else {
            $('cmt').textContent = 'Thêm danh mục';
            form.action = storeCategoryUrl;
            methodInput.disabled = true;
            methodInput.value = 'POST';
            $('cn').value = '';
            $('cg').value = 'shoe';
            $('cs').value = '';
            $('ck').value = '';
        }
        openM('cm');
    }

    $('cn').addEventListener('input', function () {
        if ($('cm_method').disabled) {
            $('cs').value = this.value
                .toLowerCase()
                .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/đ/g, 'd')
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-+|-+$/g, '');
        }
    });

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function rowH(i) {
        return `<tr>
            <td><input name="rows[${i}][size_label]" value="" oninput="prev()"></td>
            <td><input name="rows[${i}][reference_value]" value="" oninput="prev()"></td>
            <td><input type="number" name="rows[${i}][sort_order]" value="${i + 1}" oninput="prev()"></td>
            <td><button type="button" class="btn sm gray" onclick="this.closest('tr').remove();prev()">×</button></td>
        </tr>`;
    }

    function hd() {
        if ($('h1') && $('gl1')) $('h1').textContent = $('gl1').value;
        if ($('h2') && $('gl2')) $('h2').textContent = $('gl2').value;
    }

    function prev() {
        const sc = $('sc');
        const pv = $('pv');
        if (!sc || !pv) return;

        const title = esc($('gn')?.value || '');
        const c1 = esc($('gl1')?.value || '');
        const c2 = esc($('gl2')?.value || '');

        const rs = [...sc.rows]
            .map(r => {
                const inputs = r.querySelectorAll('input');
                return { s: (inputs[0]?.value || '').trim(), v: (inputs[1]?.value || '').trim() };
            })
            .filter(item => item.s !== '' || item.v !== '');

        const bodyHtml = rs.length
            ? rs.map(item => `<tr><td>${esc(item.s)}</td><td>${esc(item.v)}</td></tr>`).join('')
            : '<tr><td colspan="2" style="text-align:center;color:#999">Chưa có dòng size nào.</td></tr>';

        pv.innerHTML = `<caption style="text-align:left;font-weight:600;color:#333;padding-bottom:8px">${title}</caption><thead><tr><th>${c1}</th><th>${c2}</th></tr></thead><tbody>${bodyHtml}</tbody>`;
    }

    function addR() {
        const sc = $('sc');
        if (!sc) return;
        sc.insertAdjacentHTML('beforeend', rowH(sc.rows.length));
        prev();
    }

    document.addEventListener('input', e => {
        if (!e.target) return;
        if (['gn', 'gl1', 'gl2'].includes(e.target.id)) hd();
        if (e.target.closest('#sc') || ['gn', 'gl1', 'gl2'].includes(e.target.id)) prev();
    });

    hd();
    prev();
</script>
@endpush
