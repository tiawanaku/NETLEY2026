<?php

namespace App\Filament\Admin\Auth;

use Filament\Actions\Action;
use Filament\Auth\Pages\EditProfile;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * "Cambiar contraseña" (perfil del panel, en el menú del usuario). Si un
 * administrador le asignó o restableció la contraseña, el usuario queda
 * obligado a pasar por aquí antes de usar el sistema (ver
 * ExigirCambioContrasena): en ese caso no se pide la contraseña actual (la
 * acaba de escribir al iniciar sesión) ni hay botón Cancelar.
 */
class CambiarContrasena extends EditProfile
{
    protected static ?string $slug = 'cambiar-contrasena';

    public static function getLabel(): string
    {
        return 'Cambiar contraseña';
    }

    public function getTitle(): string|Htmlable
    {
        return 'Cambiar contraseña';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->obligado()
            ? 'Por seguridad, cambia la contraseña que te asignó el administrador antes de continuar.'
            : null;
    }

    public function hasLogo(): bool
    {
        return $this->obligado();
    }

    protected function obligado(): bool
    {
        return (bool) $this->getUser()->debe_cambiar_password;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    protected function getPasswordFormComponent(): Component
    {
        return TextInput::make('password')
            ->label('Nueva contraseña')
            ->password()
            ->revealable()
            ->required()
            ->minLength(6)
            ->autocomplete('new-password')
            // Tiene que ser distinta de la que asignó el administrador.
            ->rule(fn () => function (string $attribute, #[SensitiveParameter] $value, \Closure $fail): void {
                if (filled($value) && Hash::check($value, $this->getUser()->getAuthPassword())) {
                    $fail('La nueva contraseña debe ser distinta de la actual.');
                }
            })
            ->dehydrateStateUsing(fn (#[SensitiveParameter] $state): string => Hash::make($state))
            ->same('passwordConfirmation')
            ->validationMessages(['same' => 'Las contraseñas no coinciden.']);
    }

    protected function getPasswordConfirmationFormComponent(): Component
    {
        return TextInput::make('passwordConfirmation')
            ->label('Repite la nueva contraseña')
            ->password()
            ->revealable()
            ->required()
            ->autocomplete('new-password')
            ->dehydrated(false);
    }

    protected function getCurrentPasswordFormComponent(): Component
    {
        return TextInput::make('currentPassword')
            ->label('Contraseña actual')
            ->password()
            ->revealable()
            ->required()
            ->currentPassword(guard: Filament::getAuthGuard())
            ->validationMessages(['current_password' => 'La contraseña actual no es correcta.'])
            ->visible(fn (Get $get): bool => ! $this->obligado())
            ->dehydrated(false);
    }

    protected function mutateFormDataBeforeSave(#[SensitiveParameter] array $data): array
    {
        $data['debe_cambiar_password'] = false;

        return $data;
    }

    protected function getFormActions(): array
    {
        return $this->obligado()
            ? [$this->getSaveFormAction()]
            : parent::getFormActions();
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label('Guardar contraseña');
    }

    protected function hasFullWidthFormActions(): bool
    {
        return $this->obligado();
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()->success()->title('Contraseña actualizada');
    }

    /** Tras el cambio obligatorio, entra al sistema (inicio del panel). */
    protected function getRedirectUrl(): ?string
    {
        return Filament::getUrl();
    }
}
