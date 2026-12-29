@use('App\Services\Notification\LetterBrand')
@php
    $companyName = getWebConfig(name: 'company_name');
    $title = $template['title'] ?? null;
    $body = $template['body'] ?? null;
    $copyrightText = $template['copyright_text'] ?? null;
    $footerText = $template['footer_text'] ?? null;
    $buttonName = $template['button_name'] ?? null;
@endphp
<x-letter :title="$title ?: translate('Email Verification')" :logo="LetterBrand::logoOf(template: $template)" :glimpse="Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace('</p>', ' ', (string) $body)))), 120)">
    @include('admin-views.business-settings.email-template.' . $template['user_type'] . '-mail-template.' . $template['template_design_name'])
</x-letter>
