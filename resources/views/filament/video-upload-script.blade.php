@if(\App\Services\Bunny\VideoLibrary::ready())
<script>window.acpmVideos = @js(['start' => route('admin.videos.upload'), 'token' => csrf_token()]);</script>
@vite('resources/js/video-upload.js')
@endif
