<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Kategorije su zajedničke za sve lokale, zato ih menja samo editor.
 */
class AdminCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) ($request->validate(['q' => 'nullable|string|max:100'])['q'] ?? ''));

        // Redosled kao na javnom jelovniku
        $categories = Category::withCount('products')
            ->when($search !== '', fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', ['%'.mb_strtolower(str_replace(['%', '_'], '', $search)).'%']))
            ->ordered()
            ->get();

        return view('admin.categories.index', compact('categories', 'search'));
    }

    public function create(): View
    {
        return view('admin.categories.form', ['category' => new Category]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateCategory($request);

        Category::create($validated);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategorija dodata.');
    }

    public function edit(Category $category): View
    {
        return view('admin.categories.form', compact('category'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $validated = $this->validateCategory($request, $category);

        // Slug-ovi iz config/ordering.php (npr. 'pice' – bez popusta) ne smeju da se promene
        if ($this->isProtectedSlug($category->slug) && $validated['slug'] !== $category->slug) {
            return back()
                ->withInput()
                ->withErrors(['slug' => 'Slug ove kategorije se koristi u pravilima cena i ne može da se menja.']);
        }

        $category->update($validated);

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategorija izmenjena.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        // Kategorija sa proizvodima se ne briše – prvo prebaciti proizvode u drugu kategoriju
        if ($category->products()->exists()) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', "Kategorija \"{$category->name}\" ima proizvode. Prvo ih prebacite u drugu kategoriju.");
        }

        if ($this->isProtectedSlug($category->slug)) {
            return redirect()
                ->route('admin.categories.index')
                ->with('error', "Kategorija \"{$category->name}\" se koristi u pravilima cena i ne može da se obriše.");
        }

        DB::transaction(function () use ($category) {
            // Veze sa dodacima (category_add_on) se uklanjaju, sami dodaci ostaju
            $category->addOns()->detach();
            $category->delete();
        });

        return redirect()
            ->route('admin.categories.index')
            ->with('success', 'Kategorija obrisana.');
    }

    /**
     * @return array{name: string, slug: string}
     */
    private function validateCategory(Request $request, ?Category $category = null): array
    {
        // Prazan slug se pravi iz naziva (npr. "Jela sa mesom" → "jela-sa-mesom")
        $request->merge([
            'slug' => Str::slug($request->filled('slug') ? (string) $request->input('slug') : (string) $request->input('name')),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('categories', 'slug')->ignore($category?->id),
            ],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'slug.unique' => 'Kategorija sa ovim slug-om već postoji.',
            'slug.required' => 'Unesite naziv ili slug kategorije.',
            'sort_order.integer' => 'Redosled mora biti ceo broj.',
        ]);

        // Forma uvek šalje is_active (0/1); ako polje nije poslato, status ostaje kakav jeste (nova = aktivna).
        // Prazan redosled = na kraj jelovnika.
        $validated['is_active'] = $request->has('is_active')
            ? $request->boolean('is_active')
            : ($category?->is_active ?? true);
        $validated['sort_order'] = $validated['sort_order']
            ?? ($category?->sort_order ?? ((int) Category::max('sort_order') + 10));

        return $validated;
    }

    private function isProtectedSlug(string $slug): bool
    {
        return in_array($slug, config('ordering.discount_excluded_category_slugs', []), true);
    }
}
