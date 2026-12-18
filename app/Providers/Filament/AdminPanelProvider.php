<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Auth\CambiarContrasena;
use App\Filament\Admin\Auth\Login;
use App\Http\Middleware\ExigirCambioContrasena;
use App\Filament\Admin\Pages\Dashboard;
use App\Filament\Admin\Pages\AgendaCalendario;
use App\Filament\Admin\Pages\NuevoPago;
use App\Filament\Admin\Pages\RegistrarGastos;
use App\Filament\Admin\Pages\VerGastosCliente;
use App\Filament\Admin\Pages\SaldosPorCobrar;
use App\Filament\Admin\Pages\VerActuadosRealizar;
use App\Filament\Admin\Pages\SeguimientoDiario;
use App\Filament\Admin\Pages\InformeSeguimientoDiario;
use App\Filament\Admin\Pages\ActuadosRealizados;
use App\Filament\Admin\Pages\VerPagos;
use App\Filament\Admin\Pages\RecibosAnulados;
use App\Filament\Admin\Resources\Casos\CasoResource;
use App\Filament\Admin\Resources\Citas\CitaResource;
use App\Filament\Admin\Resources\Clientes\ClienteResource;
use App\Filament\Admin\Resources\Consultas\ConsultaResource;
use App\Filament\Admin\Support\ModoMenu;
use App\Support\AlcancePersonal;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            // "Cambiar contraseña" en el menú del usuario; obligatoria si el
            // administrador asignó la contraseña (ver ExigirCambioContrasena).
            ->profile(CambiarContrasena::class, isSimple: true)
            ->brandName('NETLEY')
            ->brandLogo(asset('images/netley-logo.png'))
            ->brandLogoHeight('3rem')
            ->favicon(asset('images/netley-mark.png'))
            ->sidebarCollapsibleOnDesktop()
            ->colors([
                // Paleta del panel interno legacy (dashboard.php): sidebar azul marino, acento celeste.
                'primary' => Color::hex('#1a2537'),
                'info' => Color::hex('#4fc3f7'),
            ])
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): HtmlString => new HtmlString('<style>'.File::get(resource_path('css/filament/admin-theme.css')).'</style>'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): HtmlString => new HtmlString('<script>'.File::get(resource_path('js/filament/dual-scrollbar.js')).'</script>'),
            )
            // "Nuevo proceso" en la barra de pestañas de la ficha del cliente
            // (ver EditCliente::getRelationManagersContentComponent()).
            ->renderHook(
                \App\Filament\Admin\Resources\Clientes\Pages\EditCliente::HOOK_FIN_PESTANAS,
                fn () => view('filament.admin.clientes.boton-nuevo-proceso'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): HtmlString => new HtmlString('<script>'.File::get(resource_path('js/filament/enter-navigation.js')).'</script>'),
            )
            // Cita elegida en el calendario: se resalta y se lleva la vista
            // hasta ella en la ficha del caso (ver CitasRelationManager).
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): HtmlString => new HtmlString('<script>'.File::get(resource_path('js/filament/cita-resaltada.js')).'</script>'),
            )
            // Selector "buscar por" a la izquierda de la barra de búsqueda de
            // las tablas de Clientes ejecutivos, Pagos y Gastos judiciales
            // (ver Concerns\BusquedaPorCampo y Support\BusquedaClientes).
            // Solo en las páginas que usan BusquedaPorCampo (tienen campoBusqueda).
            ->renderHook(
                \Filament\Tables\View\TablesRenderHook::TOOLBAR_SEARCH_BEFORE,
                function () {
                    $componente = \Livewire\Livewire::current();

                    return $componente && property_exists($componente, 'campoBusqueda')
                        ? view('filament.admin.busqueda.selector-campo', ['componente' => $componente])
                        : '';
                },
            )
            // "X" arriba a la derecha de cada pantalla: vuelve a la vista
            // anterior (ver Support\BotonCerrar).
            ->renderHook(
                PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER,
                fn (): HtmlString => new HtmlString(\App\Filament\Admin\Support\BotonCerrar::render()),
            )
            // Fecha y hora del equipo en los campos marcados data-ahora.
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): HtmlString => new HtmlString('<script>'.File::get(resource_path('js/filament/ahora-local.js')).'</script>'),
            )
            // Datos personales con mayúscula inicial (ver Support\NombrePropio).
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): HtmlString => new HtmlString('<script>'.File::get(resource_path('js/filament/nombre-propio.js')).'</script>'),
            )
            // Lista desplegable del campo Ciudad (CampoCiudad): en el <head>
            // para quedar registrada antes de que arranque Alpine.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): HtmlString => new HtmlString('<script>'.File::get(resource_path('js/filament/campo-ciudad.js')).'</script>'),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                function (): HtmlString {
                    // Abogados y procuradoras tienen un menú fijo: sin interruptor.
                    if (self::menuFijo()) {
                        return new HtmlString('');
                    }

                    $simple = ModoMenu::esSimple();
                    $url = route('admin.menu-modo.set', ['valor' => $simple ? 'completo' : 'simple']);

                    return new HtmlString(
                        '<div class="netley-menu-modo">'
                        .'<a href="'.e($url).'" class="netley-menu-modo-link" role="switch" aria-checked="'.($simple ? 'true' : 'false').'">'
                        .'<span class="netley-menu-modo-switch'.($simple ? ' is-on' : '').'"><span class="netley-menu-modo-knob"></span></span>'
                        .'<span class="netley-menu-modo-label">Menú simple</span>'
                        .'</a>'
                        .'</div>'
                    );
                },
            )
            // Abogados: menú lateral fijo, por secciones: Escritorio, Consultas (Nuevas
            // consultas, Agendados), Cliente Ejecutivo, Seguimiento (Registrar y Ejecutar actuados),
            // Pagos (Registrar pagos, Saldos por cobrar), Gastos judiciales y Agenda (los datos de cada pantalla
            // se limitan a lo suyo, ver AlcancePersonal). El resto de roles,
            // el menú de siempre.
            // Abogados: el menú lateral aparece con todas las secciones cerradas
            // al entrar. Filament recuerda en el navegador qué secciones se
            // abrieron (localStorage "collapsedGroups") y solo usa ->collapsed()
            // cuando no hay nada guardado: se borra una vez por sesión de la
            // pestaña, así las que el abogado abra después quedan abiertas.
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string|HtmlString => ! self::menuFijo() ? '' : new HtmlString(
                    "<script>try{if(!sessionStorage.getItem('netley-menu-cerrado')){localStorage.removeItem('collapsedGroups');sessionStorage.setItem('netley-menu-cerrado','1');}}catch(e){}</script>"
                ),
            )
            ->navigation(function (NavigationBuilder $builder): NavigationBuilder|bool {
                if (! self::menuFijo()) {
                    return true;
                }

                // Procuradora: solo Seguimiento, Gastos judiciales y Agenda
                // (sin Consultas, Clientes ejecutivos ni Pagos), quitando los
                // grupos de la lista de abajo.
                $grupos = AlcancePersonal::procuradora()
                    ? fn (array $g): array => array_values(array_filter($g, fn (NavigationGroup $grupo): bool => in_array($grupo->getLabel(), ['Seguimiento', 'Gastos judiciales', 'Agenda'], true)))
                    : fn (array $g): array => $g;

                // Por secciones, con los mismos nombres que el menú de siempre.
                return $builder
                    ->items([
                        NavigationItem::make('Escritorio')
                            ->icon('heroicon-o-home')
                            ->url(Dashboard::getUrl())
                            ->isActiveWhen(fn (): bool => request()->routeIs(Dashboard::getRouteName())),
                    ])
                    ->groups($grupos([
                        NavigationGroup::make('Consultas')->collapsed()->items([
                            NavigationItem::make('Nuevas consultas')
                                ->icon('heroicon-o-inbox-arrow-down')
                                ->url(ConsultaResource::getUrl('index').'?tab=nuevas')
                                ->isActiveWhen(fn (): bool => ConsultaResource::pestanaActual() === 'nuevas'),
                            NavigationItem::make('Agendados')
                                ->icon('heroicon-o-chat-bubble-left-right')
                                ->url(ConsultaResource::getUrl('index').'?tab=agendados')
                                ->isActiveWhen(fn (): bool => ConsultaResource::pestanaActual() === 'agendados'),
                            NavigationItem::make('Consultas cerradas')
                                ->icon('heroicon-o-chat-bubble-left-right')
                                ->url(ConsultaResource::getUrl('index').'?tab=cerradas')
                                ->isActiveWhen(fn (): bool => ConsultaResource::pestanaActual() === 'cerradas'),
                        ]),
                        NavigationGroup::make('Clientes ejecutivos')->collapsed()->items([
                            NavigationItem::make('Lista clientes ejecutivos')
                                ->icon('heroicon-o-identification')
                                ->url(ClienteResource::getUrl('index'))
                                ->isActiveWhen(fn (): bool => request()->routeIs(ClienteResource::getRouteBaseName().'.*')),
                            // Casos: solo los suyos (CasoResource usa ScopesToAssignedAbogado).
                            NavigationItem::make('Casos cerrados')
                                ->icon('heroicon-o-archive-box')
                                ->url(CasoResource::getUrl('index').'?tab=cerrados')
                                ->isActiveWhen(fn (): bool => CasoResource::pestanaActual() === 'cerrados'),
                            NavigationItem::make('Casos cerrados pendientes')
                                ->icon('heroicon-o-clock')
                                ->url(CasoResource::getUrl('index').'?tab=pendientes')
                                ->isActiveWhen(fn (): bool => CasoResource::pestanaActual() === 'pendientes'),
                            // Sin "Casos eliminados" (a pedido): solo administración.
                        ]),
                        // Registrar / Ejecutar actuados: solo sus casos (ver ListaSeguimientoCasos
                        // y VerActuadosRealizar).
                        NavigationGroup::make('Seguimiento')->collapsed()->items([
                            NavigationItem::make('Registrar actuados')
                                ->icon('heroicon-o-clipboard-document-check')
                                ->url(SeguimientoDiario::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(SeguimientoDiario::getRouteName()))
                                ->visible(fn (): bool => SeguimientoDiario::canAccess()),
                            NavigationItem::make('Ejecutar actuados')
                                ->icon('heroicon-o-list-bullet')
                                ->url(VerActuadosRealizar::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(VerActuadosRealizar::getRouteName()))
                                ->visible(fn (): bool => VerActuadosRealizar::canAccess()),
                            NavigationItem::make('Registrar actuados realizados')
                                ->icon('heroicon-o-document-check')
                                ->url(InformeSeguimientoDiario::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(InformeSeguimientoDiario::getRouteName()))
                                ->visible(fn (): bool => InformeSeguimientoDiario::canAccess()),
                            NavigationItem::make('Actuados realizados')
                                ->icon('heroicon-o-check-badge')
                                ->url(ActuadosRealizados::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(ActuadosRealizados::getRouteName()))
                                ->visible(fn (): bool => ActuadosRealizados::canAccess()),
                        ]),
                        NavigationGroup::make('Pagos')->collapsed()->items([
                            NavigationItem::make('Registrar pagos')
                                ->icon('heroicon-o-banknotes')
                                ->url(NuevoPago::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(NuevoPago::getRouteName())),
                            NavigationItem::make('Resumen de pagos')
                                ->icon('heroicon-o-banknotes')
                                ->url(VerPagos::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(VerPagos::getRouteName()))
                                ->visible(fn (): bool => VerPagos::canAccess()),
                            NavigationItem::make('Ver pagos anulados')
                                ->icon('heroicon-o-receipt-refund')
                                ->url(RecibosAnulados::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(RecibosAnulados::getRouteName()))
                                ->visible(fn (): bool => RecibosAnulados::canAccess()),
                            NavigationItem::make('Saldos por cobrar')
                                ->icon('heroicon-o-exclamation-circle')
                                ->url(SaldosPorCobrar::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(SaldosPorCobrar::getRouteName()))
                                ->visible(fn (): bool => SaldosPorCobrar::canAccess()),
                        ]),
                        // Gastos judiciales: solo los de sus casos (ver RegistrarGastos / VerGastosCliente).
                        NavigationGroup::make('Gastos judiciales')->collapsed()->items([
                            NavigationItem::make('Registrar gastos')
                                ->icon('heroicon-o-receipt-percent')
                                ->url(RegistrarGastos::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(RegistrarGastos::getRouteName()))
                                ->visible(fn (): bool => RegistrarGastos::canAccess()),
                            NavigationItem::make('Ver gastos')
                                ->icon('heroicon-o-eye')
                                ->url(VerGastosCliente::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(VerGastosCliente::getRouteName()))
                                ->visible(fn (): bool => VerGastosCliente::canAccess()),
                        ]),
                        NavigationGroup::make('Agenda')->collapsed()->items([
                            NavigationItem::make('Calendario')
                                ->icon('heroicon-o-calendar-days')
                                ->url(AgendaCalendario::getUrl())
                                ->isActiveWhen(fn (): bool => request()->routeIs(CitaResource::getRouteBaseName().'.*')
                                    || request()->routeIs(AgendaCalendario::getRouteName())),
                        ]),
                    ]));
            })
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                ExigirCambioContrasena::class,
            ]);
    }

    /** Menú lateral fijo, sin interruptor "Menú simple": abogados y procuradoras. */
    protected static function menuFijo(): bool
    {
        return AlcancePersonal::abogado() !== null || AlcancePersonal::procuradora();
    }
}
