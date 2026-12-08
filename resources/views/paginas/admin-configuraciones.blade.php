<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold leading-tight text-content-light">
            {{ __('Configuraciones administrativas') }}
        </h2>
    </x-slot>

    <div class="py-8">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="space-y-8">
                @livewire('modulo.admin.cta-composition-cleanup')
                @livewire('modulo.admin.bank-ledger-cleanup')
            </div>
        </div>
    </div>
</x-app-layout>
