<x-mail::message>
# {{ __('New inquiry from the website') }}

<x-mail::table>
| | |
|:--|:--|
| **{{ __('Name') }}** | {{ str_replace('|', '¦', $lead->name) }} |
| **Email** | {{ $lead->email }} |
| **{{ __('Phone') }}** | {{ str_replace('|', '¦', (string) $lead->phone) ?: '-' }} |
| **{{ __('Company') }}** | {{ str_replace('|', '¦', (string) $lead->company) ?: '-' }} |
| **{{ __('Country') }}** | {{ str_replace('|', '¦', (string) $lead->country) ?: '-' }} |
| **{{ __('Product of interest') }}** | {{ str_replace('|', '¦', (string) $lead->product_title) ?: '-' }} |
@if (filled($lead->product_other))
| **{{ __('Fish type not listed') }}** | {{ str_replace('|', '¦', (string) $lead->product_other) }} |
@endif
| **{{ __('Estimated volume') }}** | {{ str_replace('|', '¦', (string) $lead->volume) ?: '-' }} |
| **{{ __('Received') }}** | {{ $lead->created_at?->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB |
| **{{ __('Language') }}** | {{ $localeName }} |
</x-mail::table>

@if (filled($lead->custom_notes))
**{{ __('Custom order notes') }}**

<x-mail::panel>
{{ $lead->custom_notes }}
</x-mail::panel>
@endif

@if (filled($lead->message))
**{{ __('Message') }}**

<x-mail::panel>
{{ $lead->message }}
</x-mail::panel>
@endif

<x-mail::button :url="'mailto:'.$lead->email">
{{ __('Reply to :name', ['name' => $lead->name]) }}
</x-mail::button>

@if ($sheetUrl)
<x-mail::button :url="$sheetUrl" color="success">
{{ __('Open Google Sheet') }}
</x-mail::button>
@endif

{{ __('You can also press Reply on this email: it goes straight to the sender.') }}
</x-mail::message>
