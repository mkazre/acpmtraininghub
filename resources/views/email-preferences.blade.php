@php $yes = $choice === 'yes'; @endphp
<x-layout.app title="Email preferences" noindex>
    <section class="container-site py-20"><div class="card max-w-[620px] mx-auto p-10 flex flex-col gap-5">
        @if(session('done'))
            <h1 class="h-page !text-[34px]">{{ $yes ? 'Thank you' : 'You are unsubscribed' }}</h1>
            <p class="m-0">{{ $yes ? 'We will keep '.$email.' informed about programmes and events. Every email has a link to stop.' : 'We will not send any more marketing to '.$email.'. You will still get messages about programmes you take and orders you place.' }}</p>
            <div><a href="{{ route('catalogue') }}" class="btn btn-primary">Browse programmes</a></div>
        @else
            <h1 class="h-page !text-[34px]">{{ $yes ? 'Keep me informed' : 'Stop marketing emails' }}</h1>
            <p class="m-0">{{ $yes ? 'May ACPM email '.$email.' about CPD programmes and events? You can stop at any time.' : 'Press the button to stop marketing emails to '.$email.'.' }}</p>
            <form method="POST" action="{{ request()->fullUrl() }}">@csrf<button class="btn btn-primary">{{ $yes ? 'Yes, keep me informed' : 'Unsubscribe' }}</button></form>
        @endif
    </div></section>
</x-layout.app>
