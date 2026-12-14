<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService,
    ) {}

    /**
     * GET /categories (JSON) hoặc GET /admin/categories (View quản trị)
     */
    public function list(Request $request): View|JsonResponse
    {
        if ($request->route('scope') !== 'admin' && $request->expectsJson()) {
            return response()->json([
                'data' => $this->categoryService->list(),
            ]);
        }

        $categories = Category::query()->latest('id')->get();
        $groups = Schema::hasTable('size_chart_groups')
            ? DB::table('size_chart_groups')->orderBy(Schema::hasColumn('size_chart_groups', 'id') ? 'id' : 'chart_key')->get()
            : collect();

        $selectedKey = $request->query('chart_key')
            ?? (data_get($groups->first(), 'chart_key') ?? data_get($groups->first(), 'key') ?? 'shoe_vn');

        $selectedGroup = $groups->first(function ($g) use ($selectedKey) {
            return (string) (data_get($g, 'chart_key') ?? data_get($g, 'key')) === (string) $selectedKey;
        }) ?? $groups->first();

        $sizeRows = collect();
        if (Schema::hasTable('size_charts') && $selectedKey) {
            $itemKeyCol = Schema::hasColumn('size_charts', 'chart_key')
                ? 'chart_key'
                : (Schema::hasColumn('size_charts', 'group_key') ? 'group_key' : null);

            if ($itemKeyCol !== null) {
                $q = DB::table('size_charts')->where($itemKeyCol, $selectedKey);
                if (Schema::hasColumn('size_charts', 'sort_order')) {
                    $q->orderBy('sort_order');
                } elseif (Schema::hasColumn('size_charts', 'id')) {
                    $q->orderBy('id');
                }
                $sizeRows = $q->get()->map(function ($r, $i) {
                    return [
                        'size' => $r->size_label ?? $r->size ?? $r->name ?? '',
                        'range' => $r->reference_value ?? $r->note ?? $r->foot_length ?? '',
                        'sort' => $r->sort_order ?? ($i + 1),
                    ];
                });
            }
        }

        if ($selectedGroup && $sizeRows->isNotEmpty()) {
            $selectedGroup = (object) array_merge((array) $selectedGroup, ['rows' => $sizeRows->all()]);
        }

        return view('admin.categories.index', compact('categories', 'groups', 'selectedGroup', 'selectedKey'));
    }

    /**
     * GET /categories/{key}/size-chart (AJAX, JSON) - pop-up bảng chọn size
     */
    public function getSizeChart(string $key): JsonResponse
    {
        $group = $this->categoryService->getSizeChart($key);

        if (! $group) {
            return response()->json(['message' => 'Không tìm thấy bảng hướng dẫn chọn size.'], 404);
        }

        return response()->json([
            'html' => view('partials._size-chart-table', compact('group'))->render(),
        ]);
    }

    public function showCreateForm(): View
    {
        $category = new Category();
        $sizeChartGroups = Schema::hasTable('size_chart_groups')
            ? DB::table('size_chart_groups')->orderBy('chart_key')->get()
            : collect();

        return view('admin.categories.edit', compact('category', 'sizeChartGroups'));
    }

    public function create(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'group_type' => ['nullable', 'string', 'max:50'],
            'size_chart_key' => ['nullable', 'string', 'max:100'],
        ]);

        Category::create([
            'name' => $data['name'],
            'slug' => $data['slug'] ?: Str::slug($data['name']),
            'group_type' => $data['group_type'] ?? 'shoe',
            'size_chart_key' => ($data['size_chart_key'] ?? '') !== '' ? $data['size_chart_key'] : null,
        ]);

        return redirect()->route('admin.categories.index')
            ->with('success', 'Thêm danh mục thành công.');
    }

    public function showEditForm(int $id): View
    {
        $category = Category::findOrFail($id);
        $sizeChartGroups = Schema::hasTable('size_chart_groups')
            ? DB::table('size_chart_groups')->orderBy('chart_key')->get()
            : collect();

        return view('admin.categories.edit', compact('category', 'sizeChartGroups'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $category = Category::findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:255'],
            'group_type' => ['nullable', 'string', 'max:50'],
            'size_chart_key' => ['nullable', 'string', 'max:100'],
        ]);

        $category->update([
            'name' => $data['name'],
            'slug' => $data['slug'] ?: Str::slug($data['name']),
            'group_type' => $data['group_type'] ?? ($category->group_type?->value ?? 'shoe'),
            'size_chart_key' => ($data['size_chart_key'] ?? '') !== '' ? $data['size_chart_key'] : null,
        ]);

        return redirect()->route('admin.categories.index')
            ->with('success', 'Cập nhật danh mục thành công.');
    }

    public function delete(int $id): RedirectResponse
    {
        $category = Category::findOrFail($id);

        if (Schema::hasTable('products') && DB::table('products')->where('category_id', $category->id)->exists()) {
            return redirect()->route('admin.categories.index')
                ->with('error', 'Không thể xóa danh mục này vì đang có sản phẩm sử dụng.');
        }

        $category->delete();

        return redirect()->route('admin.categories.index')
            ->with('success', 'Đã xóa danh mục.');
    }

    public function listSizeCharts(): View
    {
        $groups = Schema::hasTable('size_chart_groups')
            ? DB::table('size_chart_groups')->orderBy('chart_key')->get()
            : collect();

        return view('admin.size-charts.index', compact('groups'));
    }

    public function showCreateSizeChartForm(): View
    {
        return view('admin.size-charts.create');
    }

    public function createSizeChart(Request $request): RedirectResponse
    {
        $input = $request->all();
        $chartKey = trim((string) ($input['chart_key'] ?? $input['key'] ?? ''));
        $title = trim((string) ($input['chart_name'] ?? $input['name'] ?? $input['title'] ?? $chartKey));

        if (Schema::hasTable('size_chart_groups') && $chartKey !== '') {
            $groupData = ['chart_key' => $chartKey];

            if (Schema::hasColumn('size_chart_groups', 'chart_name')) {
                $groupData['chart_name'] = $title;
            }
            if (Schema::hasColumn('size_chart_groups', 'size_column_label')) {
                $groupData['size_column_label'] = trim((string) ($input['size_column_label'] ?? $input['col1_label'] ?? 'Size')) ?: 'Size';
            }
            if (Schema::hasColumn('size_chart_groups', 'reference_column_label')) {
                $groupData['reference_column_label'] = trim((string) ($input['reference_column_label'] ?? $input['col2_label'] ?? 'Chiều dài / Ghi chú')) ?: 'Chiều dài / Ghi chú';
            }

            $updateValues = $groupData;
            unset($updateValues['chart_key']);
            DB::table('size_chart_groups')->updateOrInsert(['chart_key' => $chartKey], $updateValues);
        }

        $rows = $input['items'] ?? $input['sizes'] ?? $input['rows'] ?? [];
        if (Schema::hasTable('size_charts') && is_array($rows) && $chartKey !== '') {
            $this->syncSizeChartRows($chartKey, $rows);
        }

        if ($chartKey !== '') {
            Cache::forget("size_chart_group:{$chartKey}");
        }

        if ($request->headers->get('referer') && str_contains($request->headers->get('referer'), '/admin/categories')) {
            return redirect()->route('admin.categories.index', ['chart_key' => $chartKey ?: null])
                ->with('success', 'Đã lưu nhóm bảng size và cập nhật bảng xem trước.');
        }

        return redirect()->route('admin.size-charts.index')
            ->with('success', 'Tạo nhóm bảng size thành công.');
    }

    public function showEditSizeChartForm(string $key): View
    {
        $group = $this->categoryService->getSizeChart($key);

        return view('admin.size-charts.edit', compact('group', 'key'));
    }

    public function updateSizeChart(Request $request, string $key): RedirectResponse
    {
        $input = $request->all();
        $chartKey = trim((string) ($input['chart_key'] ?? $key));
        $title = trim((string) ($input['chart_name'] ?? $input['title'] ?? $input['name'] ?? $chartKey));

        if (Schema::hasTable('size_chart_groups') && $chartKey !== '') {
            $updateValues = [];

            if (Schema::hasColumn('size_chart_groups', 'chart_name')) {
                $updateValues['chart_name'] = $title;
            }
            if (Schema::hasColumn('size_chart_groups', 'size_column_label')) {
                $updateValues['size_column_label'] = trim((string) ($input['size_column_label'] ?? $input['col1_label'] ?? 'Size')) ?: 'Size';
            }
            if (Schema::hasColumn('size_chart_groups', 'reference_column_label')) {
                $updateValues['reference_column_label'] = trim((string) ($input['reference_column_label'] ?? $input['col2_label'] ?? 'Chiều dài / Ghi chú')) ?: 'Chiều dài / Ghi chú';
            }

            if (! empty($updateValues)) {
                DB::table('size_chart_groups')->updateOrInsert(['chart_key' => $chartKey], $updateValues);
            }
        }

        $rows = $input['items'] ?? $input['sizes'] ?? $input['rows'] ?? null;
        if (Schema::hasTable('size_charts') && is_array($rows) && $chartKey !== '') {
            $this->syncSizeChartRows($chartKey, $rows);
        }

        Cache::forget("size_chart_group:{$chartKey}");

        if ($request->headers->get('referer') && str_contains($request->headers->get('referer'), '/admin/categories')) {
            return redirect()->route('admin.categories.index', ['chart_key' => $chartKey])
                ->with('success', 'Đã lưu bảng size và cập nhật bảng xem trước.');
        }

        return redirect()->route('admin.size-charts.index')
            ->with('success', 'Cập nhật bảng size thành công.');
    }

    public function deleteSizeChart(string $key): RedirectResponse
    {
        if (Category::query()->where('size_chart_key', $key)->exists()) {
            return back()->with('error', 'Không thể xóa nhóm bảng size vì vẫn còn danh mục đang sử dụng.');
        }

        DB::table('size_charts')->where('chart_key', $key)->delete();
        DB::table('size_chart_groups')->where('chart_key', $key)->delete();
        Cache::forget("size_chart_group:{$key}");

        return redirect()->route('admin.size-charts.index')
            ->with('success', 'Đã xóa nhóm bảng size.');
    }

    private function syncSizeChartRows(string $chartKey, array $rows): void
    {
        DB::table('size_charts')->where('chart_key', $chartKey)->delete();

        foreach ($rows as $idx => $row) {
            if (! is_array($row)) {
                continue;
            }
            $sizeVal = trim((string) ($row['size_label'] ?? $row['size'] ?? $row['label'] ?? $row['name'] ?? ''));
            $noteVal = trim((string) ($row['reference_value'] ?? $row['range'] ?? $row['note'] ?? $row['description'] ?? $row['foot_length'] ?? $row['length'] ?? ''));
            if ($sizeVal === '' && $noteVal === '') {
                continue;
            }

            $rawMin = $row['reference_min'] ?? null;
            if ($rawMin === null || $rawMin === '') {
                preg_match('/-?\d+(?:[.,]\d+)?/', $noteVal, $m);
                $rawMin = isset($m[0]) ? str_replace(',', '.', $m[0]) : 0;
            }
            $minVal = is_numeric($rawMin) ? (float) $rawMin : 0.0;

            $rawMax = $row['reference_max'] ?? null;
            if ($rawMax !== null && $rawMax !== '' && is_numeric(str_replace(',', '.', (string) $rawMax))) {
                $maxVal = (float) str_replace(',', '.', (string) $rawMax);
            } else {
                preg_match_all('/-?\d+(?:[.,]\d+)?/', $noteVal, $matches);
                $maxVal = (! empty($matches[0]) && count($matches[0]) >= 2)
                    ? (float) str_replace(',', '.', end($matches[0]))
                    : $minVal;
            }

            $sortRaw = $row['sort_order'] ?? $row['sort'] ?? null;

            DB::table('size_charts')->insert([
                'chart_key' => $chartKey,
                'size_label' => $sizeVal,
                'reference_value' => $noteVal !== '' ? $noteVal : null,
                'reference_min' => $minVal,
                'reference_max' => $maxVal,
                'sort_order' => ($sortRaw !== null && $sortRaw !== '') ? (int) $sortRaw : (int) $idx,
            ]);
        }
    }
}
