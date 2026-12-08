<?php

namespace App\Exports;

use App\Models\City;
use App\Models\Country;
use App\Models\State;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use pxlrbt\FilamentExcel\Columns\Column;
use pxlrbt\FilamentExcel\Exports\ExcelExport;

class UsersHrExport extends ExcelExport
{
    public const GLOBAL_EXPORT_ROLES = [
        'RH Corp',
        'RH CORP',
        'Administrador',
        'Super Administrador',
        'Admin',
    ];

    public const SEDE_EXPORT_ROLES = [
        'RH',
        'Gerente',
    ];

    protected ?string $model = User::class;

    /**
     * @var array<int, string|false>
     */
    private static array $countryCache = [];

    /**
     * @var array<int, string|false>
     */
    private static array $stateCache = [];

    /**
     * @var array<int, string|false>
     */
    private static array $cityCache = [];

    public function setUp(): void
    {
        $this->useTableQuery();
        $this->withFilename(fn (): string => 'usuarios_rh_'.now()->format('Y-m-d'));
        $this->modifyQueryUsing(function (Builder $query): Builder {
            $query->with([
                'sede:id,name',
                'department:id,name',
                'position:id,name',
            ]);

            return self::applyRoleScope($query, auth()->user());
        });
        $this->withColumns($this->buildColumns());
    }

    public static function canExport(?User $authUser): bool
    {
        if (! $authUser) {
            return false;
        }

        return $authUser->hasAnyRole(array_merge(
            self::GLOBAL_EXPORT_ROLES,
            self::SEDE_EXPORT_ROLES,
            ['Supervisor']
        ));
    }

    public static function applyRoleScope(Builder $query, ?User $authUser): Builder
    {
        if (! $authUser) {
            return $query->whereRaw('1 = 0');
        }

        if ($authUser->hasAnyRole(self::GLOBAL_EXPORT_ROLES)) {
            return $query;
        }

        if ($authUser->hasAnyRole(self::SEDE_EXPORT_ROLES)) {
            if (filled($authUser->sede_id)) {
                return $query->where('users.sede_id', $authUser->sede_id);
            }

            return $query->whereRaw('1 = 0');
        }

        if ($authUser->hasRole('Supervisor')) {
            if (filled($authUser->position_id)) {
                return $query->where('users.status', true)
                    ->whereNotNull('users.department_id')
                    ->whereNotNull('users.position_id')
                    ->whereNotNull('users.sede_id')
                    ->whereHas('position', fn (Builder $q) => $q->where('supervisor_id', $authUser->position_id));
            }

            return $query->whereRaw('1 = 0');
        }

        return $query->where('users.id', $authUser->id);
    }

    /**
     * @param  array<int, string|false>  $countries
     * @param  array<int, string|false>  $states
     * @param  array<int, string|false>  $cities
     */
    public static function seedGeoCaches(array $countries = [], array $states = [], array $cities = []): void
    {
        self::$countryCache = $countries + self::$countryCache;
        self::$stateCache = $states + self::$stateCache;
        self::$cityCache = $cities + self::$cityCache;
    }

    public static function clearGeoCaches(): void
    {
        self::$countryCache = [];
        self::$stateCache = [];
        self::$cityCache = [];
    }

    public static function resolveCountryName(mixed $value): string
    {
        return self::resolveGeoName($value, self::$countryCache, Country::class);
    }

    public static function resolveStateName(mixed $value): string
    {
        return self::resolveGeoName($value, self::$stateCache, State::class);
    }

    public static function resolveCityName(mixed $value): string
    {
        return self::resolveGeoName($value, self::$cityCache, City::class);
    }

    public static function formatDate(mixed $value): string
    {
        if (blank($value)) {
            return '';
        }

        try {
            return Carbon::parse($value)->format('d/m/Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    public static function formatScholarship(?string $value): string
    {
        return self::mapOption($value, [
            'Preparatoria' => 'Preparatoria o bachillerato',
            'TSU' => 'Técnico Superior',
            'otro' => 'Sin información',
        ]);
    }

    public static function formatStaffType(?string $value): string
    {
        return self::mapOption($value, [
            'Proyecto' => 'Por Obra o Proyecto',
            'Indeterminado' => 'Tiempo Indeterminado',
            'Temporal' => 'Por Tiempo Determinado (temporal)',
            'Honorarios' => 'Honorarios',
        ]);
    }

    public static function formatContractType(?string $value): string
    {
        return self::mapOption($value, [
            'Confianza' => 'De Confianza',
            'Sindicalizado' => 'Sindicalizado',
            'Ninguno' => 'Ninguno',
        ]);
    }

    public static function formatWorkShift(?string $value): string
    {
        return self::mapOption($value, [
            'Diurno' => 'Fijo Diurno (6:00 a 20:00)',
            'Nocturno' => 'Fijo Nocturno (20:00 a 6:00)',
            'Mixto' => 'Mixto',
        ]);
    }

    public static function formatTimeInPosition(?string $value): string
    {
        return self::mapOption($value, [
            'lt_6m' => 'Menos de 6 meses',
            '6m_1y' => 'Entre 6 meses y 1 año',
            '1_4y' => 'Entre 1 a 4 años',
            '5_9y' => 'Entre 5 a 9 años',
            '10_14y' => 'Entre 10 a 14 años',
            '15_19y' => 'Entre 15 a 19 años',
            '20_24y' => 'Entre 20 a 24 años',
            '25_plus' => '25 años o más',
        ]);
    }

    /**
     * @return array<int, Column>
     */
    protected function buildColumns(): array
    {
        return [
            Column::make('status')
                ->heading('Estatus')
                ->getStateUsing(fn (User $record): string => $record->status ? 'Activo' : 'Inactivo'),
            Column::make('profile_photo')
                ->heading('Foto de Perfil')
                ->getStateUsing(fn (User $record): string => filled($record->profile_photo) ? 'Sí' : 'No'),
            Column::make('employee_code')
                ->heading('Código de Empleado')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('employee_number')
                ->heading('Número de Empleado')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('name')
                ->heading('Nombre(s)'),
            Column::make('first_name')
                ->heading('Primer Apellido'),
            Column::make('last_name')
                ->heading('Segundo Apellido'),
            Column::make('email')
                ->heading('Correo Electrónico'),
            Column::make('phone')
                ->heading('Teléfono')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('curp')
                ->heading('CURP')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('rfc')
                ->heading('RFC')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('imss')
                ->heading('NSS / IMSS')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('sex')
                ->heading('Sexo'),
            Column::make('marital_status')
                ->heading('Estado Civil'),
            Column::make('birthdate')
                ->heading('Fecha de Nacimiento')
                ->getStateUsing(fn (User $record): string => self::formatDate($record->birthdate)),
            Column::make('nationality')
                ->heading('Nacionalidad'),
            Column::make('birth_country')
                ->heading('País de Nacimiento')
                ->getStateUsing(fn (User $record): string => self::resolveCountryName($record->birth_country)),
            Column::make('birth_state')
                ->heading('Estado de Nacimiento')
                ->getStateUsing(fn (User $record): string => self::resolveStateName($record->birth_state)),
            Column::make('birth_city')
                ->heading('Ciudad de Nacimiento')
                ->getStateUsing(fn (User $record): string => self::resolveCityName($record->birth_city)),
            Column::make('disability')
                ->heading('Discapacidad'),
            Column::make('address')
                ->heading('Dirección'),
            Column::make('colony')
                ->heading('Colonia'),
            Column::make('cp')
                ->heading('Código Postal')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('city')
                ->heading('Ciudad / Municipio')
                ->getStateUsing(fn (User $record): string => self::resolveCityName($record->city)),
            Column::make('state')
                ->heading('Estado')
                ->getStateUsing(fn (User $record): string => self::resolveStateName($record->state)),
            Column::make('emergency_name')
                ->heading('Contacto de Emergencia'),
            Column::make('relationship_contact')
                ->heading('Parentesco (Emergencia)'),
            Column::make('emergency_phone')
                ->heading('Teléfono de Emergencia')
                ->format(NumberFormat::FORMAT_TEXT),
            Column::make('scholarship')
                ->heading('Escolaridad')
                ->getStateUsing(fn (User $record): string => self::formatScholarship($record->scholarship)),
            Column::make('career')
                ->heading('Área de Estudio / Carrera'),
            Column::make('sede.name')
                ->heading('Sede / Central')
                ->getStateUsing(fn (User $record): string => (string) ($record->sede?->name ?? '')),
            Column::make('department.name')
                ->heading('Departamento')
                ->getStateUsing(fn (User $record): string => (string) ($record->department?->name ?? '')),
            Column::make('position.name')
                ->heading('Puesto')
                ->getStateUsing(fn (User $record): string => (string) ($record->position?->name ?? '')),
            Column::make('mi')
                ->heading('Marcas Internas (MI)')
                ->getStateUsing(fn (User $record): string => $record->mi ? 'Sí' : 'No'),
            Column::make('entry_date')
                ->heading('Fecha de Ingreso')
                ->getStateUsing(fn (User $record): string => self::formatDate($record->entry_date)),
            Column::make('staff_type')
                ->heading('Tipo de Contratación')
                ->getStateUsing(fn (User $record): string => self::formatStaffType($record->staff_type)),
            Column::make('contract_type')
                ->heading('Tipo de Personal')
                ->getStateUsing(fn (User $record): string => self::formatContractType($record->contract_type)),
            Column::make('work_shift')
                ->heading('Turno de Trabajo')
                ->getStateUsing(fn (User $record): string => self::formatWorkShift($record->work_shift)),
            Column::make('rotates_shifts')
                ->heading('Rota Turnos')
                ->getStateUsing(fn (User $record): string => $record->rotates_shifts ? 'Sí' : 'No'),
            Column::make('time_in_position')
                ->heading('Tiempo en el Puesto Actual')
                ->getStateUsing(fn (User $record): string => self::formatTimeInPosition($record->time_in_position)),
            Column::make('experience_years')
                ->heading('Años de Experiencia Laboral'),
        ];
    }

    /**
     * @param  array<int, string|false>  $cache
     */
    private static function resolveGeoName(mixed $value, array &$cache, string $modelClass): string
    {
        if (blank($value)) {
            return '';
        }

        $stringValue = trim((string) $value);
        if (! ctype_digit($stringValue)) {
            return $stringValue;
        }

        $id = (int) $stringValue;
        if (! array_key_exists($id, $cache)) {
            $name = $modelClass::withTrashed()->whereKey($id)->value('name');
            $cache[$id] = filled($name) ? (string) $name : false;
        }

        return $cache[$id] !== false ? $cache[$id] : $stringValue;
    }

    /**
     * @param  array<string, string>  $map
     */
    private static function mapOption(?string $value, array $map): string
    {
        if (blank($value)) {
            return '';
        }

        return $map[$value] ?? $value;
    }
}
