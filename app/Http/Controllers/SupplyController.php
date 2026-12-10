<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Supply;
use App\Models\SupplyLog;
use Illuminate\Support\Facades\Auth;
use App\Models\Category;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SupplyController extends Controller
{
    public function index(Request $request)
    {
        $query = Supply::query();

        if ($request->filled('category')) {
            $query->where('category', $request->string('category')->toString());
        }

        if ($request->status == 'low_stock') {
            $query->whereColumn('quantity', '<=', 'min_stock')
                  ->where('quantity', '>', 0);
        }

        if ($request->status == 'out_of_stock') {
            $query->where('quantity', '<=', 0);
        }

        if ($request->status == 'in_stock') {
            $query->whereColumn('quantity', '>', 'min_stock');
        }

        // Allow searching by name or item/serial number if requested
        if ($request->filled('search')) {
            $search = $request->search;
            $variantColumns = (new Supply)->variantColumns();
            $query->where(function($q) use ($search, $variantColumns) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('item_number', 'like', "%{$search}%")
                  ->orWhere('serial_number', 'like', "%{$search}%");
                foreach ($variantColumns as $column) {
                    $q->orWhere($column, 'like', "%{$search}%");
                }
            });
        }

        $supplies = $query->get();

        $categories = Category::all();

        // Phase 1: Backend Metrics & Analytics Calculations
        $totalsupply = Supply::sum('quantity');
        $wellStocked = Supply::whereColumn('quantity', '>', 'min_stock')->count();
        $lowStock = Supply::whereColumn('quantity', '<=', 'min_stock')
            ->where('quantity', '>', 0)
            ->count();

        $latestPeriodStart = now()->subDays(13)->startOfDay();
        $previousPeriodStart = now()->subDays(27)->startOfDay();
        $previousPeriodEnd = now()->subDays(14)->endOfDay();
        $rate = function (int|float $current, int|float $previous): array {
            if ($previous == 0) {
                return [
                    'value' => $current > 0 ? '+100%' : 'No change',
                    'state' => $current > 0 ? 'up' : 'flat',
                    'icon' => $current > 0 ? '▲' : '•',
                ];
            }

            $change = round((($current - $previous) / $previous) * 100, 1);

            return [
                'value' => $change > 0 ? '+' . abs($change) . '%' : ($change < 0 ? '-' . abs($change) . '%' : 'No change'),
                'state' => $change > 0 ? 'up' : ($change < 0 ? 'down' : 'flat'),
                'icon' => $change > 0 ? '▲' : ($change < 0 ? '▼' : '•'),
            ];
        };

        $supplyTrends = [
            'total' => $rate(
                Supply::whereBetween('created_at', [$latestPeriodStart, now()])->sum('quantity'),
                Supply::whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->sum('quantity')
            ),
            'low' => $rate(
                Supply::whereColumn('quantity', '<=', 'min_stock')->where('quantity', '>', 0)->whereBetween('created_at', [$latestPeriodStart, now()])->count(),
                Supply::whereColumn('quantity', '<=', 'min_stock')->where('quantity', '>', 0)->whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->count()
            ),
            'well' => $rate(
                Supply::whereColumn('quantity', '>', 'min_stock')->whereBetween('created_at', [$latestPeriodStart, now()])->count(),
                Supply::whereColumn('quantity', '>', 'min_stock')->whereBetween('created_at', [$previousPeriodStart, $previousPeriodEnd])->count()
            ),
        ];

        // Step 1 Integration: Dynamic view switching based on user role
        $user = Auth::user();
        $view = ($user && $user->role === 'admin') 
            ? 'admin.admin_supplies'   // Renders resources/views/admin/supplies.blade.php
            : 'bhw.supplies';    // Renders resources/views/bhw/supplies.blade.php

        return view($view, compact(
            'supplies',
            'totalsupply',
            'wellStocked',
            'lowStock',
            'supplyTrends',
            'categories',
        ));
    }

    private function requireSupplyWrite(): void
    {
        abort_unless(auth()->user()->hasWriteAccess('supplies'), 403, 'Unauthorized action. Your account has read-only access to supplies.');
    }

    public function deposit(Request $request)
    {
        $this->requireSupplyWrite();

        $request->validate([
            'supply_id' => 'nullable|integer|exists:supplies,id|required_without:name',
            'name' => 'nullable|string|max:255|required_without:supply_id',
            'packs' => 'required|array|min:1', // Updated from 'batches' to 'packs'
            'packs.*.item_number' => 'nullable|string|max:255|distinct:ignore_case|unique:supplies,item_number',
            'packs.*.serial_number' => 'nullable|string|max:255',
            'packs.*.quantity' => 'required|integer|min:1',
            'packs.*.unit' => 'nullable|string|max:50',
            'packs.*.expiration_date' => 'required|date',
            'packs.*.supplier' => 'nullable|string|max:255',
        ]);

        $template = $this->resolveCatalog($request->only('supply_id', 'name'));
        $variantAttributes = $template->only($template->variantColumns());

        DB::transaction(function () use ($request, $template, $variantAttributes) {
            foreach ($request->input('packs') as $batchData) {
                $supply = Supply::create([
                    'name' => $template->name,
                    'category' => $template->category ?? 'Supplies',
                    'min_stock' => $template->min_stock ?? 5,
                    'item_number' => $batchData['item_number'] ?? null,
                    'serial_number' => $batchData['serial_number'] ?? null,
                    'quantity' => $batchData['quantity'],
                    'unit' => $batchData['unit'] ?? null,
                    'expiration_date' => $batchData['expiration_date'],
                    'supplier' => $batchData['supplier'] ?? null,
                    'status' => 'Available'
                ] + $variantAttributes);

                SupplyLog::create([
                    'action' => 'deposit',
                    'supply_id' => $supply->id,
                    'quantity' => $batchData['quantity'],
                    'user_id' => Auth::id(),
                    'citizen_id' => null,
                    'notes' => 'New batch deposited',
                ]);
            }
        });

        return back()->with('success', 'New batches deposited successfully.');
    }

    public function release(Request $request)
    {
        $this->requireSupplyWrite();

        $validated = $request->validate([
            'id' => 'required|integer|exists:supplies,id',
            'quantity' => 'required|integer|min:1',
            'citizen_id' => 'required|integer',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated) {
            $supply = Supply::query()->lockForUpdate()->findOrFail($validated['id']);
            $this->deductStock($supply, (int) $validated['quantity'], 'release', (int) $validated['citizen_id'], $validated['notes'] ?? null);
        });

        return back();
    }

    public function create()
    {
        $categories = Category::all(); // Fetch categories from the database
        
        return view('bhw.supply_create', compact('categories')); // Pass them to the form
    }
    
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:255',
            'min_stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'dosage_form' => ['nullable', Rule::in(Supply::FORMS)],
            'strength' => 'nullable|string|max:100',
        ]);

        $this->requireSupplyWrite();

        $variantColumns = (new Supply)->variantColumns();
        foreach (array_diff(['dosage_form', 'strength'], $variantColumns) as $column) {
            if ($request->filled($column)) {
                throw ValidationException::withMessages([
                    $column => 'Medicine variants are temporarily unavailable. Please contact your administrator before adding this item.',
                ]);
            }
        }

        $name = trim($request->name);
        $category = trim($request->category);
        $variant = new Supply([
            'name' => $name, 'category' => $category,
            'dosage_form' => $request->input('dosage_form') ?: null,
            'strength' => trim($request->input('strength') ?? '') ?: null,
        ]);
        $duplicate = Supply::query()->get()->contains(fn ($item) => $item->catalog_key === $variant->catalog_key);
        if ($duplicate) {
            throw ValidationException::withMessages([
                'name' => 'This item with the same category, form and strength already exists. Deposit stock into the existing item instead.',
            ]);
        }

        // New catalogs start empty; existing records and stock are never renamed.
        Supply::create([
            'name' => $name,
            'category' => $category,
            'description' => $request->input('description'),
            'quantity' => 0, // Starts at zero until a batch is deposited
            'min_stock' => $request->min_stock,
            'status' => 'Out of Stock'
        ] + $variant->only($variantColumns));

        return redirect()->route(auth()->user()->role === 'admin' ? 'admin.supplies' : 'supplies.index')->with('success', 'Item catalog created successfully.');
    }

    public function withdrawBatch(Request $request)
    {
        $this->requireSupplyWrite();

        $validated = $request->validate([
            'supply_id' => 'required|exists:supplies,id',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string'
        ]);

        DB::transaction(function () use ($validated) {
            $supply = Supply::query()->lockForUpdate()->findOrFail($validated['supply_id']);
            $this->deductStock($supply, (int) $validated['quantity'], 'withdraw', null, $validated['notes'] ?? 'Specific batch stock withdrawal');
        });

        return back()->with('success', 'Stock successfully withdrawn from the selected batch.');
    }

    public function withdrawItem(Request $request)
    {
        $this->requireSupplyWrite();

        $validated = $request->validate([
            'supply_id' => 'nullable|integer|exists:supplies,id|required_without:name',
            'name' => 'nullable|string|max:255|required_without:supply_id',
            'quantity' => 'required|integer|min:1',
            'notes' => 'nullable|string',
        ]);

        DB::transaction(function () use ($validated) {
            $item = $this->resolveCatalog($validated);
            $packs = Supply::sameCatalog($item)
                ->where('quantity', '>', 0)
                ->orderByRaw('expiration_date IS NULL')
                ->orderBy('expiration_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $available = (int) $packs->sum('quantity');
            $remaining = (int) $validated['quantity'];

            if ($remaining > $available) {
                throw ValidationException::withMessages(['quantity' => "The withdrawal quantity exceeds the available item stock (Max: {$available})."]);
            }

            foreach ($packs as $pack) {
                if ($remaining === 0) {
                    break;
                }
                $quantity = min($remaining, (int) $pack->quantity);
                $this->deductStock($pack, $quantity, 'withdraw', null, $validated['notes'] ?? 'Item stock withdrawal');
                $remaining -= $quantity;
            }
        });

        return back()->with('success', 'Stock successfully withdrawn from the selected item.');
    }

    private function deductStock(Supply $supply, int $quantity, string $action, ?int $citizenId, ?string $notes): void
    {
        $updated = Supply::whereKey($supply->id)
            ->where('quantity', '>=', $quantity)
            ->decrement('quantity', $quantity);

        if (!$updated) {
            throw ValidationException::withMessages(['quantity' => 'The requested quantity exceeds the available stock. Refresh the inventory and try again.']);
        }

        $supply->refresh();
        if ((int) $supply->quantity === 0) {
            $supply->update(['status' => 'Out of Stock']);
        }

        SupplyLog::create([
            'action' => $action,
            'supply_id' => $supply->id,
            'quantity' => $quantity,
            'user_id' => Auth::id(),
            'citizen_id' => $citizenId,
            'notes' => $notes,
        ]);
    }

    private function resolveCatalog(array $data): Supply
    {
        if (!empty($data['supply_id'])) {
            return Supply::findOrFail($data['supply_id']);
        }

        $items = Supply::where('name', $data['name'])->get()->unique('catalog_key');
        if ($items->count() !== 1) {
            throw ValidationException::withMessages([
                'supply_id' => 'Select a specific catalog item, including its form and strength.',
            ]);
        }

        return $items->first();
    }

    public function archiveItem($id)
    {
        $this->requireSupplyWrite();
        DB::transaction(function () use ($id) {
            $item = Supply::findOrFail($id);
            $packs = Supply::sameCatalog($item)->lockForUpdate()->get();
            foreach ($packs as $pack) {
                SupplyLog::create([
                    'action' => 'archive', 'supply_id' => $pack->id,
                    'quantity' => $pack->quantity, 'user_id' => Auth::id(),
                    'citizen_id' => null, 'notes' => 'Archived supply item and its packs',
                ]);
                $pack->delete();
            }
        });
        return back()->with('success', 'Supply item and its packs archived. Restore them from the Supplies archive.');
    }

    public function destroy($id)
    {
        $this->requireSupplyWrite();

        $supply = Supply::findOrFail($id);

        SupplyLog::create([
            'action' => 'archive',
            'supply_id' => $supply->id,
            'quantity' => $supply->quantity,
            'user_id' => Auth::id(),
            'citizen_id' => null,
            'notes' => 'Archived supply batch',
        ]);

        $supply->delete();

        return back()->with('success', 'Supply archived. You can restore it from the archive.');
    }

    public function storeCategory(Request $request)
    {
        $request->validate(['name' => 'required|string|unique:categories,name|max:255']);
        Category::create(['name' => $request->name]);
        return redirect()->back()->with('success', 'Category added successfully.');
    }

    public function updateCategory(Request $request, $id)
    {
        $request->validate(['name' => 'required|string|unique:categories,name,' . $id . '|max:255']);
        $category = Category::findOrFail($id);
        $category->update(['name' => $request->name]);
        return redirect()->back()->with('success', 'Category updated successfully.');
    }

    public function destroyCategory($id)
    {
        $category = Category::findOrFail($id);
        $category->delete();
        return redirect()->back()->with('success', 'Category archived successfully.');
    }
}
