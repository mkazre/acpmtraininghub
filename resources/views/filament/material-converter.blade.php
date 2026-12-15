<script>
    window.acpmMaterialPages = @js(['base' => url('admin/material-pages'), 'token' => csrf_token(), 'pdfAssets' => asset('vendor/pdfjs')]);
</script>
@vite('resources/js/material-converter.js')
