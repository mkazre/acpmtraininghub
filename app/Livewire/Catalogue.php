<?php

namespace App\Livewire;

use App\Models\Course;
use App\Models\CourseCategory;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Catalogue extends Component
{
    use WithPagination;

    #[Url(as: 'category', except: '')]
    public string $category = '';

    #[Url(except: '')]
    public string $q = '';

    #[Url(except: 'order')]
    public string $sort = 'order';

    #[Url(except: false)]
    public bool $free = false;

    #[Url(except: false)]
    public bool $paid = false;

    #[Url(except: '')]
    public string $format = '';

    public function mount(?string $initialCategory = null): void
    {
        if ($initialCategory && ! $this->category) {
            $this->category = $initialCategory;
        }
    }

    public function updating($name): void
    {
        if (in_array($name, ['category', 'q', 'sort', 'free', 'paid', 'format'])) {
            $this->resetPage();
        }
    }

    public function pick(string $slug): void
    {
        $this->category = $slug;
        $this->resetPage();
    }

    public function clear(): void
    {
        $this->reset(['category', 'q', 'free', 'paid', 'format']);
        $this->sort = 'order';
        $this->resetPage();
    }

    public function render()
    {
        $categories = CourseCategory::withCount(['courses' => fn ($q) => $q->published()])->orderBy('sort')->orderBy('name')->get();
        $current = $categories->firstWhere('slug', $this->category);

        $query = Course::published()->with(['category', 'liveSessions'])
            ->withAvg(['reviews' => fn ($r) => $r->where('is_approved', true)], 'rating');

        if ($current) {
            $query->where('category_id', $current->id);
        }
        if ($this->format) {
            $query->where('format', $this->format);
        }
        if ($term = trim($this->q)) {
            $query->where(function ($w) use ($term) {
                $w->where('title', 'like', "%{$term}%")
                    ->orWhere('summary', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%")
                    ->orWhereHas('facilitator', fn ($f) => $f->where('name', 'like', "%{$term}%"));
            });
        }
        if ($this->free xor $this->paid) {
            $this->free
                ? $query->where(fn ($w) => $w->whereIn('access_mode', ['open', 'free'])->orWhere('price_cents', 0))
                : $query->whereNotIn('access_mode', ['open', 'free'])->where('price_cents', '>', 0);
        }
        match ($this->sort) {
            'cpd' => $query->orderByDesc('cpd_credits'),
            'price' => $query->orderByRaw('COALESCE(sale_price_cents, price_cents) asc'),
            'title' => $query->orderBy('title'),
            'newest' => $query->orderByDesc('published_at')->orderByDesc('id'),
            default => $query->orderBy('sort')->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id'), // the order set in the admin panel
        };

        return view('livewire.catalogue', [
            'categories' => $categories,
            'current' => $current,
            'courses' => $query->paginate(12),
            'total' => Course::published()->count(),
        ]);
    }
}
