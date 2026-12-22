@component('mail::message')

# {{ __('You are invited to join :business!', ['business' => $owner->business->name]) }}

{{ __('Hello :name,', ['name' => $account->name]) }}

{{ __('You have been invited to join **:business** business by **:owner**, the administrator of the business. To activate your account, please reset your password by clicking the button below.', ['business' => $owner->business->name, 'owner' => $owner->name]) }}


@component('mail::button',['url'=>$verificationUrl])
{{ __('Activate & Reset Password') }}
@endcomponent

{{ __('This activation link will expire in :count minutes. If the link has expired, ask the administrator **:owner** for the initial password, or request a password reset link:', ['count' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'), 'owner' => $owner->name]) }} [{{ __('Forgot your password?') }}]({{ config('app.url') }}/forgot-password)

{{ __('If you think this email is sent to you by mistake, you can ignore it and no further action is required.') }}

{{ __('Regards,') }}<br>
{{ __('CornerTill') }}

@component('mail::subcopy')

{{-- The same text (and key) as the subcopy of Laravel's notification emails. --}}
{{ __("If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:", ['actionText' => __('Activate & Reset Password')]) }} <br/><span class="break-all"><a href="{{ $verificationUrl }}">{{ $verificationUrl }}</a></span>

@endcomponent

@endcomponent
