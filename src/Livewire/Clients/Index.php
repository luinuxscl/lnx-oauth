<?php

namespace Luinuxscl\LnxOAuth\Livewire\Clients;

use App\Models\User;
use Closure;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Laravel\Passport\Client;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Luinuxscl\LnxOAuth\Clients\ApiClients;
use Luinuxscl\LnxOAuth\Scopes\ScopeRegistry;

/**
 * OAuth 2 client credentials administration screen for `root`.
 *
 * Access is restricted exclusively to the `root` role — checked on mount,
 * on every render, and on every Livewire action.
 */
#[Title('lnx-oauth::oauth.clients.title')]
class Index extends Component
{
    public const FORM_MODAL = 'oauth-client-form';

    public const SECRET_MODAL = 'oauth-client-secret';

    public const REVOKE_MODAL = 'oauth-client-revoke';

    #[Locked]
    public ?string $editingId = null;

    public string $name = '';

    /** @var list<string> */
    public array $selectedScopes = [];

    #[Locked]
    public ?string $revokingId = null;

    #[Locked]
    public ?string $createdClientId = null;

    #[Locked]
    public ?string $createdSecret = null;

    public function mount(): void
    {
        $this->guard();
    }

    public function render(): View
    {
        $this->guard();

        $apiClients = app(ApiClients::class);
        $clients = Client::query()
            ->whereJsonContains('grant_types', 'client_credentials')
            ->orderBy('created_at')
            ->get();

        $lastUsedByClient = [];
        foreach ($clients as $client) {
            $lastUsedByClient[(string) $client->getKey()] = $apiClients->lastUsedAt($client);
        }

        $scopeLabels = [];
        foreach (app(ScopeRegistry::class)->all() as $scope => $definition) {
            $translated = __($definition['label']);
            $scopeLabels[$scope] = is_string($translated) ? $translated : $definition['label'];
        }

        return view('lnx-oauth::livewire.clients.index', [
            'clients' => $clients,
            'scopeGroups' => self::scopeGroups(),
            'scopeLabels' => $scopeLabels,
            'lastUsedByClient' => $lastUsedByClient,
            'tokenUrl' => route('lnx-oauth.token'),
        ]);
    }

    /**
     * Registered scopes grouped by package, for the form checkboxes.
     *
     * @return array<string, array<string, array{package: string, label: string, permission: string}>>
     */
    public static function scopeGroups(): array
    {
        $groups = [];

        foreach (app(ScopeRegistry::class)->all() as $scope => $definition) {
            $groups[$definition['package']][$scope] = $definition;
        }

        return $groups;
    }

    public function openCreate(): void
    {
        $this->guard();

        $this->resetForm();
        $this->resetErrorBag();

        Flux::modal(self::FORM_MODAL)->show();
    }

    public function openEdit(string $clientId): void
    {
        $this->guard();

        $client = $this->activeClient($clientId);

        $this->resetErrorBag();
        $this->editingId = (string) $client->getKey();
        $name = $client->getAttribute('name');
        $this->name = is_string($name) ? $name : '';

        $rawScopes = $client->getAttribute('scopes');
        /** @var list<string> $scopes */
        $scopes = is_array($rawScopes)
            ? array_values(array_filter($rawScopes, 'is_string'))
            : [];
        $this->selectedScopes = $scopes;

        Flux::modal(self::FORM_MODAL)->show();
    }

    public function cancelForm(): void
    {
        $this->guard();

        $this->resetForm();
        $this->resetErrorBag();

        Flux::modal(self::FORM_MODAL)->close();
    }

    public function save(): void
    {
        $this->guard();

        $registeredScopes = array_keys(app(ScopeRegistry::class)->all());

        $rules = [
            'selectedScopes' => [
                'required',
                'array',
                'min:1',
                function (string $attribute, mixed $value, Closure $fail) use ($registeredScopes): void {
                    if (! is_array($value)) {
                        return;
                    }

                    foreach ($value as $scope) {
                        if (! is_string($scope) || ! in_array($scope, $registeredScopes, true)) {
                            $fail(__('lnx-oauth::oauth.clients.errors.scopes_invalid'));

                            return;
                        }
                    }
                },
            ],
        ];

        if ($this->editingId === null) {
            $rules['name'] = ['required', 'string', 'max:255'];
        }

        $this->validate($rules, [
            'name.required' => __('lnx-oauth::oauth.clients.errors.name_required'),
            'name.max' => __('lnx-oauth::oauth.clients.errors.name_required'),
            'selectedScopes.required' => __('lnx-oauth::oauth.clients.errors.scopes_required'),
            'selectedScopes.min' => __('lnx-oauth::oauth.clients.errors.scopes_required'),
        ]);

        /** @var list<string> $scopes */
        $scopes = array_values(array_unique(array_filter($this->selectedScopes, 'is_string')));

        if ($this->editingId !== null) {
            $client = $this->activeClient($this->editingId);
            app(ApiClients::class)->updateScopes($client, $scopes);

            $this->cancelForm();
            Flux::toast(variant: 'success', text: __('lnx-oauth::oauth.clients.toast.updated'));

            return;
        }

        $created = app(ApiClients::class)->create(trim($this->name), $scopes);

        $this->cancelForm();
        $this->createdClientId = (string) $created['client']->getKey();
        $this->createdSecret = $created['secret'];

        Flux::modal(self::SECRET_MODAL)->show();
        Flux::toast(variant: 'success', text: __('lnx-oauth::oauth.clients.toast.created'));
    }

    public function closeSecretModal(): void
    {
        $this->guard();

        $this->createdClientId = null;
        $this->createdSecret = null;

        Flux::modal(self::SECRET_MODAL)->close();
    }

    public function confirmRevoke(string $clientId): void
    {
        $this->guard();

        $this->activeClient($clientId);

        $this->revokingId = $clientId;

        Flux::modal(self::REVOKE_MODAL)->show();
    }

    public function cancelRevoke(): void
    {
        $this->guard();

        $this->revokingId = null;

        Flux::modal(self::REVOKE_MODAL)->close();
    }

    public function revoke(): void
    {
        $this->guard();

        $client = $this->revokingId !== null
            ? Client::query()
                ->whereJsonContains('grant_types', 'client_credentials')
                ->where('revoked', false)
                ->find($this->revokingId)
            : null;

        $this->revokingId = null;

        if ($client === null) {
            Flux::modal(self::REVOKE_MODAL)->close();

            return;
        }

        app(ApiClients::class)->revoke($client);

        Flux::modal(self::REVOKE_MODAL)->close();
        Flux::toast(variant: 'success', text: __('lnx-oauth::oauth.clients.toast.revoked'));
    }

    private function guard(): void
    {
        $user = Auth::user();

        if (! $user instanceof User || ! $user->hasRole('root')) {
            abort(403);
        }
    }

    private function activeClient(string $clientId): Client
    {
        return Client::query()
            ->whereJsonContains('grant_types', 'client_credentials')
            ->where('revoked', false)
            ->findOrFail($clientId);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->name = '';
        $this->selectedScopes = [];
    }
}
