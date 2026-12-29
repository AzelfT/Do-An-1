<x-app-layout>
    <x-slot name="title">Hồ sơ</x-slot>
    <div class="max-w-2xl">
        <x-page-header title="Hồ sơ" />
        <div class="space-y-6">
            <div class="panel p-6">@include('profile.partials.update-profile-information-form')</div>
            <div class="panel p-6">@include('profile.partials.update-password-form')</div>
            @if ($user->isStudent())
                <div class="panel p-6">@include('profile.partials.delete-user-form')</div>
            @endif
        </div>
    </div>
</x-app-layout>
