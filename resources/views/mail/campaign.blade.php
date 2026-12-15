<x-mail::message>
# {{ $campaign->heading }}

@if($firstName)Dear {{ $firstName }},
@endif

@foreach(preg_split('/\R{2,}/', trim($campaign->body)) as $paragraph)
{!! nl2br(e($paragraph)) !!}

@endforeach
@foreach($courses as $course)
<x-mail::panel>
**{{ $course->title }}**<br>
{{ implode(' · ', array_filter([$course->cpd_credits > 0 ? $course->cpd_label : null, $course->price_label])) }}

[View programme]({{ $course->url }})
</x-mail::panel>
@endforeach

<x-mail::button :url="route('catalogue')">Browse all programmes</x-mail::button>

You receive this email because you agreed to hear from ACPM about training. [Unsubscribe]({{ $unsubscribe }})
</x-mail::message>
