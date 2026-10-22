{{-- The mail header: the company logo instead of the app name. Mail clients (Outlook) do not all show WebP, so a
     logo uploaded in the admin is used only when it is a PNG or a JPEG; otherwise the PNG copy in public/images/brand. --}}
@props(['url'])
@php
    $logo = null;
    try {
        $media = \App\Models\SiteSetting::current()->getFirstMedia('logo');
        $logo = $media && in_array($media->mime_type, ['image/png', 'image/jpeg'], true) ? $media->getUrl() : null;
    } catch (\Throwable) {
        // the mail must still go out when the settings cannot be read
    }
    $logo ??= asset('images/brand/logo-mail.png');
@endphp
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ $logo }}" alt="{{ trim(strip_tags($slot)) }}" width="180" style="width: 180px; max-width: 100%; height: auto; border: 0;">
</a>
</td>
</tr>
