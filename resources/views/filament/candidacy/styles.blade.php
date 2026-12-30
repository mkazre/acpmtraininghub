@once
<style>
    .cand { font-size: 14px; color: #12263F; }
    .cand-grid { display: grid; gap: 12px; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); }
    .cand-tile { border: 1px solid #E3E7ED; background: #fff; padding: 14px 16px; }
    .cand-tile .k { color: #4A5A6E; font-size: 12px; margin: 0; }
    .cand-tile .v { font-size: 20px; font-weight: 700; margin: 2px 0 0; }
    .cand-tile .s { color: #4A5A6E; font-size: 12px; margin: 4px 0 0; }
    .cand-stages { display: grid; gap: 1px; background: #E3E7ED; border: 1px solid #E3E7ED; margin-bottom: 14px; }
    .cand-stages div { padding: 8px 10px; background: #fff; font-size: 12px; }
    .cand-stages .done { background: #E6F4EC; }
    .cand-stages .cur { background: #012D6B; color: #fff; }
    .cand-next { border-left: 4px solid #A29061; background: #FAF8F2; padding: 12px 16px; margin-bottom: 14px; }
    .cand-next.over { border-left-color: #A4262C; background: #FBEAEA; }
    .cand table { width: 100%; border-collapse: collapse; }
    .cand th, .cand td { border-bottom: 1px solid #E3E7ED; padding: 6px 8px; text-align: left; vertical-align: top; }
    .cand th { font-size: 12px; color: #4A5A6E; font-weight: 600; background: #F5F7FA; }
    .cand .ok { color: #17663A; font-weight: 600; }
    .cand .muted { color: #4A5A6E; }
    .cand .bar { height: 6px; background: #DDE3EA; margin-top: 6px; } .cand .bar span { display: block; height: 6px; background: #17663A; }
    .cand a { color: #0B5CAD; text-decoration: underline; }
</style>
@endonce
