<?php

namespace App\Support;

/**
 * Block library for the visual builder. Every block uses the .b-* classes in resources/css/blocks.css
 * so pages built by editors always match the approved ACPM design. Client copy stays as [placeholders].
 */
class BuilderBlocks
{
    protected static function svg(string $path): string
    {
        return '<svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">'.$path.'</svg>';
    }

    public static function all(): array
    {
        $i = [
            'section' => '<rect x="3" y="5" width="18" height="14"/><path d="M3 9h18"/>',
            'cols2' => '<rect x="3" y="5" width="8" height="14"/><rect x="13" y="5" width="8" height="14"/>',
            'cols3' => '<rect x="2" y="5" width="6" height="14"/><rect x="9" y="5" width="6" height="14"/><rect x="16" y="5" width="6" height="14"/>',
            'cols4' => '<rect x="2" y="6" width="4" height="12"/><rect x="7.3" y="6" width="4" height="12"/><rect x="12.6" y="6" width="4" height="12"/><rect x="18" y="6" width="4" height="12"/>',
            'h' => '<path d="M6 4v16M18 4v16M6 12h12"/>',
            'text' => '<path d="M4 6h16M4 10h16M4 14h10M4 18h13"/>',
            'btn' => '<rect x="3" y="8" width="18" height="8"/><path d="M8 12h8"/>',
            'img' => '<rect x="3" y="4" width="18" height="16"/><circle cx="9" cy="10" r="2"/><path d="m21 17-5-5-9 8"/>',
            'video' => '<rect x="3" y="5" width="18" height="14"/><path d="m10 9 5 3-5 3z"/>',
            'hero' => '<rect x="2" y="4" width="20" height="16"/><path d="M5 9h8M5 12h6M5 15h4"/><rect x="15" y="8" width="5" height="8"/>',
            'steps' => '<path d="M4 7h4M10 7h4M16 7h4"/><path d="M4 11h4M10 11h4M16 11h4"/>',
            'band' => '<rect x="2" y="7" width="20" height="10"/><path d="M5 12h8"/><rect x="15" y="10" width="5" height="4"/>',
            'stats' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'cards' => '<rect x="3" y="4" width="8" height="7"/><rect x="13" y="4" width="8" height="7"/><rect x="3" y="13" width="8" height="7"/><rect x="13" y="13" width="8" height="7"/>',
            'quote' => '<path d="M7 7h4v4c0 3-2 5-4 6M15 7h4v4c0 3-2 5-4 6"/>',
            'faq' => '<path d="M4 6h16M4 12h16M4 18h16"/><path d="M18 4v4M18 10v4"/>',
            'cert' => '<rect x="4" y="3" width="16" height="18"/><path d="M8 8h8M8 12h8"/><circle cx="12" cy="17" r="2"/>',
            'spacer' => '<path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/>',
            'divider' => '<path d="M3 12h18"/>',
            'grid' => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
            'cal' => '<rect x="3" y="5" width="18" height="16"/><path d="M3 10h18M8 3v4M16 3v4"/>',
            'news' => '<rect x="3" y="4" width="18" height="16"/><path d="M7 8h10M7 12h10M7 16h6"/>',
            'chart' => '<path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/>',
            'form' => '<rect x="4" y="3" width="16" height="18"/><path d="M8 8h8M8 12h8M8 16h4"/>',
            'search' => '<circle cx="11" cy="11" r="6"/><path d="m20 20-4-4"/>',
            'megaphone' => '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1zM15 9a3 3 0 0 1 0 6"/>',
            'progress' => '<rect x="3" y="10" width="18" height="4"/><rect x="3" y="10" width="11" height="4" fill="currentColor"/>',
            'html' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M14 5l-4 14"/>',
            'tabs' => '<path d="M3 8h6V5h6v3h6v12H3z"/>',
        ];

        $b = fn (string $id, string $label, string $cat, string $icon, string|array $content) => ['id' => $id, 'label' => $label, 'category' => $cat, 'media' => static::svg($i[$icon]), 'content' => $content];
        $dyn = fn (string $type, string $attrs = '') => '<x-dynamic type="'.$type.'"'.($attrs ? ' '.$attrs : '').'></x-dynamic>';

        return [
            // Layout
            $b('section', 'Section', 'Layout', 'section', '<section class="b-section"><div class="b-container b-stack"><div class="b-stack-sm"><p class="b-eyebrow">[EYEBROW]</p><h2 class="b-h2">[Section heading]</h2><p class="b-lead b-muted">[Supporting sentence]</p></div></div></section>'),
            $b('section-navy', 'Navy section', 'Layout', 'section', '<section class="b-section bg-navy"><div class="b-container b-stack"><div class="b-stack-sm"><p class="b-eyebrow">[EYEBROW]</p><h2 class="b-h2">[Section heading]</h2><p class="b-lead">[Supporting sentence]</p></div></div></section>'),
            $b('section-surface', 'Grey section', 'Layout', 'section', '<section class="b-section bg-surface"><div class="b-container b-stack"><h2 class="b-h2">[Section heading]</h2></div></section>'),
            $b('container-narrow', 'Narrow container', 'Layout', 'section', '<section class="b-section"><div class="b-container is-narrow b-stack-sm"><h2 class="b-h2">[Heading]</h2><div class="b-text"><p>[Body copy]</p></div></div></section>'),
            $b('cols-2', '2 columns', 'Layout', 'cols2', '<div class="b-columns"><div class="b-col b-stack-sm"><h3 class="b-h3">[Column heading]</h3><p class="b-muted">[Column text]</p></div><div class="b-col b-stack-sm"><h3 class="b-h3">[Column heading]</h3><p class="b-muted">[Column text]</p></div></div>'),
            $b('cols-3', '3 columns', 'Layout', 'cols3', '<div class="b-grid cols-3"><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div></div>'),
            $b('cols-4', '4 columns', 'Layout', 'cols4', '<div class="b-grid cols-4"><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div><div class="b-stack-sm"><h3 class="b-h3">[Heading]</h3><p class="b-muted">[Text]</p></div></div>'),
            $b('spacer', 'Spacer', 'Layout', 'spacer', '<div class="b-spacer"></div>'),
            $b('divider', 'Divider', 'Layout', 'divider', '<div class="b-divider"></div>'),

            // Basic
            $b('h1', 'Heading 1', 'Basic', 'h', '<h1 class="b-h1">[Page headline]</h1>'),
            $b('h2', 'Heading 2', 'Basic', 'h', '<h2 class="b-h2">[Section heading]</h2>'),
            $b('h3', 'Heading 3', 'Basic', 'h', '<h3 class="b-h3">[Sub-heading]</h3>'),
            $b('eyebrow', 'Eyebrow', 'Basic', 'text', '<p class="b-eyebrow">[EYEBROW LABEL]</p>'),
            $b('text', 'Text', 'Basic', 'text', '<div class="b-text"><p>[Body copy. Click to edit.]</p></div>'),
            $b('lead', 'Lead paragraph', 'Basic', 'text', '<p class="b-lead">[Introductory sentence]</p>'),
            $b('buttons', 'Buttons', 'Basic', 'btn', '<div class="b-buttons"><a href="/programmes" class="b-btn is-navy">Browse programmes</a><a href="/contact-us" class="b-btn is-outline">Contact us</a></div>'),
            $b('button', 'Button', 'Basic', 'btn', '<a href="#" class="b-btn is-gold">[Button label]</a>'),
            $b('link', 'Arrow link', 'Basic', 'text', '<a href="/programmes" class="b-link">View all programmes →</a>'),
            $b('image', 'Image', 'Basic', 'img', ['type' => 'image', 'classes' => ['b-image'], 'activate' => true]),
            $b('video', 'Video', 'Basic', 'video', '<div class="b-video"><iframe src="https://www.youtube.com/embed/" allowfullscreen title="Video"></iframe></div>'),
            $b('html', 'Custom code', 'Basic', 'html', '<div class="b-code">[Paste embed code in Code view]</div>'),

            // ACPM design sections
            $b('hero', 'Hero (navy)', 'ACPM sections', 'hero', file_exists($p = resource_path('builder-seeds/home.html')) ? (preg_match('~<section class="b-section is-flush bg-navy">.*?</section>~s', file_get_contents($p), $m) ? $m[0] : '') : ''),
            $b('heading-row', 'Heading + link', 'ACPM sections', 'h', '<div class="b-heading-row"><div class="b-stack-sm"><p class="b-eyebrow">[EYEBROW]</p><h2 class="b-h2">[Section heading]</h2></div><a href="/programmes" class="b-link">View all →</a></div>'),
            $b('steps', 'Steps (01–04)', 'ACPM sections', 'steps', '<div class="b-steps"><div class="b-step"><span class="b-step-num">01</span><h3>[Step]</h3><p>[Description]</p></div><div class="b-step"><span class="b-step-num">02</span><h3>[Step]</h3><p>[Description]</p></div><div class="b-step"><span class="b-step-num">03</span><h3>[Step]</h3><p>[Description]</p></div><div class="b-step is-accent"><span class="b-step-num">04</span><h3>[Step]</h3><p>[Description]</p></div></div>'),
            $b('band-gold', 'CTA band (gold)', 'ACPM sections', 'band', '<div class="b-band-wrap"><div class="b-band"><div class="b-band-copy"><p class="b-eyebrow">[EYEBROW]</p><h2 class="b-h2">[Call to action heading]</h2></div><a href="#" class="b-btn is-ink">[Button]</a></div></div>'),
            $b('band-navy', 'CTA band (navy)', 'ACPM sections', 'band', '<div class="b-band-wrap"><div class="b-band is-navy"><div class="b-band-copy"><p class="b-eyebrow">[EYEBROW]</p><h2 class="b-h2">[Call to action heading]</h2></div><a href="#" class="b-btn is-gold">[Button]</a></div></div>'),
            $b('stats', 'Stats', 'ACPM sections', 'stats', '<div class="b-stats"><div class="b-stat"><strong>[00]</strong><span>[Label]</span></div><div class="b-stat"><strong>[00]</strong><span>[Label]</span></div><div class="b-stat"><strong>[00]</strong><span>[Label]</span></div><div class="b-stat"><strong>[00]</strong><span>[Label]</span></div></div>'),
            $b('cards', 'Feature cards', 'ACPM sections', 'cards', '<div class="b-grid cols-3"><div class="b-card"><span class="b-icon">★</span><h3>[Feature]</h3><p class="b-muted">[Description]</p></div><div class="b-card"><span class="b-icon">★</span><h3>[Feature]</h3><p class="b-muted">[Description]</p></div><div class="b-card"><span class="b-icon">★</span><h3>[Feature]</h3><p class="b-muted">[Description]</p></div></div>'),
            $b('quote', 'Testimonial', 'ACPM sections', 'quote', '<figure class="b-quote"><blockquote>“[Testimonial quote]”</blockquote><cite>[Name]<span>[Role, Company]</span></cite></figure>'),
            $b('faq', 'FAQ / accordion', 'ACPM sections', 'faq', '<div class="b-accordion"><details open><summary>[Question one?]</summary><div class="b-acc-body">[Answer]</div></details><details><summary>[Question two?]</summary><div class="b-acc-body">[Answer]</div></details><details><summary>[Question three?]</summary><div class="b-acc-body">[Answer]</div></details></div>'),
            $b('cert', 'Certificate card', 'ACPM sections', 'cert', '<div class="b-cert"><div class="b-cert-top"><span class="b-cert-label">CERTIFICATE OF COMPLETION</span><span class="b-verified">Verified</span></div><p class="b-cert-title">[Programme title]</p><div class="b-rule"></div><div class="b-cert-grid"><div><span>Awarded to</span><strong>[Delegate name]</strong></div><div><span>CPD credits</span><strong>3 credits</strong></div></div></div>'),
            $b('strip', 'Heading strip', 'ACPM sections', 'band', '<section class="b-section is-tight bg-surface"><div class="b-container b-strip"><h2>[Short statement]</h2><a href="#" class="b-btn is-navy">[Button]</a></div></section>'),

            // Dynamic (live data)
            $b('dyn-courses', 'Programme grid', 'Dynamic content', 'grid', $dyn('course-grid', 'data-limit="6" data-sort="newest"')),
            $b('dyn-featured', 'Featured programmes', 'Dynamic content', 'grid', $dyn('course-grid', 'data-limit="3" data-sort="featured"')),
            $b('dyn-cats', 'Category cards', 'Dynamic content', 'cards', $dyn('category-grid', 'data-limit="9"')),
            $b('dyn-sessions', 'Upcoming sessions', 'Dynamic content', 'cal', $dyn('upcoming-sessions', 'data-limit="4"')),
            $b('dyn-posts', 'Latest insights', 'Dynamic content', 'news', $dyn('latest-posts', 'data-limit="3"')),
            $b('dyn-progress', 'Learner progress', 'Dynamic content', 'progress', $dyn('learner-progress', 'data-limit="3"')),
            $b('dyn-cpd', 'CPD summary', 'Dynamic content', 'chart', $dyn('cpd-summary')),
            $b('dyn-form', 'Form', 'Dynamic content', 'form', $dyn('form', 'data-form="contact"')),
            $b('dyn-tokens', 'Token packs', 'Dynamic content', 'cards', $dyn('token-packs')),
            $b('dyn-search', 'Search bar', 'Dynamic content', 'search', $dyn('search')),
            $b('dyn-announce', 'Announcement', 'Dynamic content', 'megaphone', $dyn('announcement')),
        ];
    }
}
