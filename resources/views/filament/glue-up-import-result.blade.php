@php
    ['result' => $result, 'checked' => $checked] = ['result' => $this->result, 'checked' => $this->checked];
    $c = $result['count'];
    $rows = array_filter([
        'Members' => [['New', $c['members_new']], ['Already here', $c['members_known']], ['ID numbers stored, encrypted', $c['id_numbers']]],
        'Former members' => [['New, marked as lapsed', $c['lapsed_new']], ['Already here', $c['lapsed_known']]],
        'Leads' => [['New', $c['leads_new']], ['Already here', $c['leads_known']], ['Became a member', $c['leads_converted']], ['May not get marketing', $c['opted_out']]],
        'Companies' => [['New', $c['companies_new']], ['Already here', $c['companies_known']], ['Double names joined', $c['companies_joined']], ['People linked to a company', $c['people_linked']]],
    ]);
    $missing = array_diff(['contacts', 'companies', 'members'], $result['files']);
@endphp
<div style="display:flex;flex-direction:column;gap:24px">
    <div style="border:1px solid #DDE3EA;border-left:4px solid {{ $checked ? '#A29061' : '#17663A' }};background:#fff;color:#12263F;padding:20px 24px">
        <p style="margin:0;font-weight:700;font-size:18px">{{ $checked ? 'This is what will happen. Nothing has been saved yet.' : 'Done. This was imported.' }}</p>
        @if($checked && $missing)<p style="margin:6px 0 0;font-size:14px;color:#4A5A6E">Not included: {{ implode(' and ', $missing) }}. That is fine if you only want to add the others.</p>@endif
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:20px;margin-top:18px">
            @foreach($rows as $title => $lines)
                <div>
                    <p style="margin:0 0 6px;font-weight:700">{{ $title }}</p>
                    @foreach($lines as [$label, $n])
                        <p style="margin:0;display:flex;justify-content:space-between;gap:12px;border-top:1px solid #EEF1F5;padding:6px 0;font-size:14px"><span style="color:#4A5A6E">{{ $label }}</span><strong>{{ number_format($n) }}</strong></p>
                    @endforeach
                </div>
            @endforeach
        </div>
        @unless($checked)
            <p style="margin:18px 0 0;font-size:14px;display:flex;flex-wrap:wrap;gap:18px"><a href="{{ url('/admin/acpm-members') }}" style="font-weight:600;color:#0B4DA2">See the members</a><a href="{{ url('/admin/leads') }}" style="font-weight:600;color:#0B4DA2">See the leads</a><a href="{{ url('/admin/corporate-accounts') }}" style="font-weight:600;color:#0B4DA2">See the companies</a></p>
        @endunless
    </div>
    @if($result['notes'])
        <div style="border:1px solid #DDE3EA;background:#fff;color:#12263F;padding:20px 24px">
            <p style="margin:0;font-weight:700;font-size:18px">Worth checking in Glue Up</p>
            <p style="margin:4px 0 12px;font-size:14px;color:#4A5A6E">These records are imported as they are.</p>
            @foreach($result['notes'] as $what => $people)
                <details style="border-top:1px solid #EEF1F5;padding:10px 0;font-size:14px">
                    <summary style="cursor:pointer;font-weight:600">{{ $what }} ({{ count($people) }})</summary>
                    <ul style="margin:8px 0 0;padding-left:20px;list-style:disc">@foreach($people as $p)<li>{{ $p }}</li>@endforeach</ul>
                </details>
            @endforeach
        </div>
    @endif
</div>
