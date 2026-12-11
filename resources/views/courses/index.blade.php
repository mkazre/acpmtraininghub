<x-layout.app :title="$category?->name ?? 'All programmes'" :seo="$category" active="programmes">
    <livewire:catalogue :initial-category="$category?->slug" />
</x-layout.app>
