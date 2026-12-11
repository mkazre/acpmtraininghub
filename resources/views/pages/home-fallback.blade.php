<x-layout.app active="home">
    <div class="b-root builder-content">
        {!! app(\App\Services\PageRenderer::class)->render(file_get_contents(resource_path('builder-seeds/home.html'))) !!}
    </div>
</x-layout.app>
