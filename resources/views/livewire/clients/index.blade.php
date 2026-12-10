<section class="w-full space-y-6">
    <x-lnx-ui::page-header :title="__('lnx-oauth::oauth.clients.title')" :subtitle="__('lnx-oauth::oauth.clients.subtitle')" icon="key">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="openCreate">
                {{ __('lnx-oauth::oauth.clients.create') }}
            </flux:button>
        </x-slot:actions>
    </x-lnx-ui::page-header>

    <div class="rounded-lg border border-zinc-200 p-4 dark:border-white/10" x-data="{ copied: false }">
        <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-oauth::oauth.clients.token_url_label') }}</flux:text>

        <div class="mt-1 flex flex-wrap items-center justify-between gap-2">
            <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $tokenUrl }}</code>

            <button
                type="button"
                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                x-on:click="navigator.clipboard?.writeText(@js($tokenUrl)).then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
            >
                <span x-show="! copied">{{ __('lnx-oauth::oauth.clients.copy') }}</span>
                <span x-show="copied" x-cloak>{{ __('lnx-oauth::oauth.clients.copied') }}</span>
            </button>
        </div>
    </div>

    <div class="space-y-4">
        @forelse ($clients as $client)
            @php
                $clientId = (string) $client->getKey();
                $clientScopes = is_array($client->scopes) ? $client->scopes : [];
                $clientLastUsed = $lastUsedByClient[$clientId] ?? null;
            @endphp

            <div
                class="rounded-lg border border-zinc-200 p-4 dark:border-white/10"
                data-client="{{ $clientId }}"
                wire:key="client-{{ $clientId }}"
                x-data="{ copied: false }"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="sm">
                                <span class="break-all">{{ $client->name }}</span>
                            </flux:heading>

                            @if ($client->revoked)
                                <flux:badge color="zinc" size="sm">{{ __('lnx-oauth::oauth.clients.status.revoked') }}</flux:badge>
                            @else
                                <flux:badge color="emerald" size="sm">{{ __('lnx-oauth::oauth.clients.status.active') }}</flux:badge>
                            @endif
                        </div>

                        <div class="mt-2 flex flex-wrap items-center gap-2">
                            <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-oauth::oauth.clients.fields.client_id') }}:</flux:text>
                            <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $clientId }}</code>

                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="navigator.clipboard?.writeText(@js($clientId)).then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
                            >
                                <span x-show="! copied">{{ __('lnx-oauth::oauth.clients.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ __('lnx-oauth::oauth.clients.copied') }}</span>
                            </button>
                        </div>

                        <flux:text class="mt-2 block text-sm text-zinc-500 dark:text-zinc-400">
                            {{ __('lnx-oauth::oauth.clients.scopes_label', [
                                'scopes' => collect($clientScopes)->map(fn (string $scope): string => $scopeLabels[$scope] ?? $scope)->implode(', '),
                            ]) }}
                        </flux:text>

                        <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                            @if ($clientLastUsed !== null)
                                {{ __('lnx-oauth::oauth.clients.last_used', ['date' => $clientLastUsed->isoFormat('L LT')]) }}
                            @else
                                {{ __('lnx-oauth::oauth.clients.last_used', ['date' => __('lnx-oauth::oauth.clients.never_used')]) }}
                            @endif
                        </flux:text>
                    </div>
                </div>

                @if (! $client->revoked)
                    <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                        <flux:button size="sm" variant="ghost" wire:click="openEdit('{{ $clientId }}')">
                            {{ __('lnx-oauth::oauth.clients.actions.edit_scopes') }}
                        </flux:button>

                        <flux:button size="sm" variant="danger" wire:click="confirmRevoke('{{ $clientId }}')">
                            {{ __('lnx-oauth::oauth.clients.revoke') }}
                        </flux:button>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                <flux:text class="font-medium">{{ __('lnx-oauth::oauth.clients.empty') }}</flux:text>
                <flux:text class="mt-1 block text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-oauth::oauth.clients.empty_help') }}
                </flux:text>
            </div>
        @endforelse
    </div>

    <flux:modal name="oauth-client-form" class="md:max-w-lg">
        <form wire:submit="save" class="space-y-5">
            <flux:heading size="lg">
                {{ $editingId !== null ? __('lnx-oauth::oauth.clients.edit_title') : __('lnx-oauth::oauth.clients.create_title') }}
            </flux:heading>

            @if ($editingId === null)
                <flux:input wire:model="name" :label="__('lnx-oauth::oauth.clients.fields.name')" :placeholder="__('lnx-oauth::oauth.clients.fields.name_placeholder')" required />
            @else
                <flux:input :value="$name" :label="__('lnx-oauth::oauth.clients.fields.name')" disabled />
            @endif

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('lnx-oauth::oauth.clients.fields.scopes') }}</flux:heading>

                @foreach ($scopeGroups as $package => $scopes)
                    <div>
                        <flux:text class="text-sm font-medium">{{ ucfirst($package) }}</flux:text>

                        <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                            @foreach ($scopes as $scope => $definition)
                                <flux:checkbox wire:key="scope-{{ $scope }}" wire:model="selectedScopes" value="{{ $scope }}" :label="__($definition['label'])" />
                            @endforeach
                        </div>
                    </div>
                @endforeach

                @error('selectedScopes')
                    <flux:text class="text-sm text-red-600 dark:text-red-400">{{ $message }}</flux:text>
                @enderror
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelForm">
                    {{ __('lnx-oauth::oauth.clients.actions.cancel') }}
                </flux:button>
                <flux:button type="submit" variant="primary">
                    {{ __('lnx-oauth::oauth.clients.actions.save') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="oauth-client-secret" class="md:max-w-lg" x-on:close="$wire.closeSecretModal()">
        @if ($createdSecret !== null && $createdClientId !== null)
            <div class="space-y-4">
                <flux:heading size="lg">{{ __('lnx-oauth::oauth.clients.secret_modal.title') }}</flux:heading>

                <flux:callout icon="exclamation-triangle">
                    <flux:callout.text>{{ __('lnx-oauth::oauth.clients.secret_modal.warning') }}</flux:callout.text>
                </flux:callout>

                <div class="space-y-3">
                    <div x-data="{ copied: false }">
                        <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-oauth::oauth.clients.fields.client_id') }}</flux:text>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $createdClientId }}</code>
                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="navigator.clipboard?.writeText(@js($createdClientId)).then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
                            >
                                <span x-show="! copied">{{ __('lnx-oauth::oauth.clients.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ __('lnx-oauth::oauth.clients.copied') }}</span>
                            </button>
                        </div>
                    </div>

                    <div x-data="{ copied: false }">
                        <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-oauth::oauth.clients.fields.client_secret') }}</flux:text>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $createdSecret }}</code>
                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="navigator.clipboard?.writeText(@js($createdSecret)).then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
                            >
                                <span x-show="! copied">{{ __('lnx-oauth::oauth.clients.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ __('lnx-oauth::oauth.clients.copied') }}</span>
                            </button>
                        </div>
                    </div>

                    <div x-data="{ copied: false }">
                        <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('lnx-oauth::oauth.clients.fields.token_url') }}</flux:text>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <code class="break-all font-mono text-xs text-zinc-700 dark:text-zinc-300">{{ $tokenUrl }}</code>
                            <button
                                type="button"
                                class="text-xs text-zinc-500 transition hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200"
                                x-on:click="navigator.clipboard?.writeText(@js($tokenUrl)).then(() => { copied = true; setTimeout(() => copied = false, 1500); })"
                            >
                                <span x-show="! copied">{{ __('lnx-oauth::oauth.clients.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ __('lnx-oauth::oauth.clients.copied') }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <flux:button type="button" variant="primary" wire:click="closeSecretModal">
                        {{ __('lnx-oauth::oauth.clients.actions.close') }}
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    <flux:modal name="oauth-client-revoke" class="md:max-w-md">
        <form wire:submit="revoke" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('lnx-oauth::oauth.clients.revoke_title') }}</flux:heading>
                <flux:text class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                    {{ __('lnx-oauth::oauth.clients.revoke_description') }}
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:button type="button" variant="ghost" wire:click="cancelRevoke">
                    {{ __('lnx-oauth::oauth.clients.actions.cancel') }}
                </flux:button>
                <flux:button type="submit" variant="danger">
                    {{ __('lnx-oauth::oauth.clients.revoke_confirm') }}
                </flux:button>
            </div>
        </form>
    </flux:modal>
</section>
