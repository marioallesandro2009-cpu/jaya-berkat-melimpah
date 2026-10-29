<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\AdminAccess;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Who can enter the admin, and the way to take it away: "Cabut akses" for someone who leaves or is dismissed
 * (see App\Support\AdminAccess), "Batas akses" for temporary access, "Pulihkan akses" to give it back.
 * Accounts are created with `php artisan admin:create`, never here, and never deleted (the record of who had access stays).
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Akses';

    protected static ?string $modelLabel = 'Akun Admin';

    protected static ?string $pluralModelLabel = 'Akun Admin';

    protected static ?string $navigationLabel = 'Akun Admin';

    protected static ?int $navigationSort = 10;

    private const STATUS = [
        'active' => ['Aktif', 'success'],
        'limited' => ['Aktif sampai batas', 'info'],
        'expired' => ['Akses habis', 'warning'],
        'revoked' => ['Dicabut', 'danger'],
        'none' => ['Bukan admin', 'gray'],
    ];

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('is_admin', true);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->recordUrl(null)
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable()->weight('medium'),
                TextColumn::make('email')->label('Email')->searchable()->copyable(),
                TextColumn::make('status')
                    ->label('Akses')
                    ->state(fn (User $record): string => $record->accessStatus())
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUS[$state][0])
                    ->color(fn (string $state): string => self::STATUS[$state][1]),
                TextColumn::make('access_expires_at')->label('Batas akses')->dateTime('d M Y H:i', 'Asia/Jakarta')->placeholder('Tanpa batas'),
                TextColumn::make('access_revoked_at')->label('Dicabut pada')->dateTime('d M Y H:i', 'Asia/Jakarta')->placeholder('-')->toggleable(),
                TextColumn::make('created_at')->label('Dibuat')->dateTime('d M Y', 'Asia/Jakarta')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                Action::make('limit')
                    ->label('Batas akses')
                    ->icon(Heroicon::OutlinedClock)
                    ->color('gray')
                    ->visible(fn (User $record): bool => $record->access_revoked_at === null)
                    ->modalDescription('Setelah waktu ini panel tertutup untuk akun ini (cocok untuk kontraktor atau magang). Kosongkan untuk tanpa batas. Waktu dalam WIB.')
                    ->fillForm(fn (User $record): array => ['until' => $record->access_expires_at?->timezone('Asia/Jakarta')])
                    ->schema([
                        DateTimePicker::make('until')->label('Akses berlaku sampai')->timezone('Asia/Jakarta')->minDate(now())->seconds(false),
                    ])
                    ->action(function (User $record, array $data): void {
                        if (filled($data['until']) && ($refusal = AdminAccess::refusal($record, auth()->user()))) {
                            Notification::make()->danger()->title('Tidak bisa dibatasi')->body($refusal)->send();

                            return;
                        }

                        AdminAccess::limit($record, filled($data['until']) ? Carbon::parse($data['until'], 'Asia/Jakarta')->utc() : null);
                        Notification::make()->success()->title(filled($data['until']) ? 'Batas akses disimpan' : 'Batas akses dihapus')->send();
                    }),
                Action::make('revoke')
                    ->label('Cabut akses')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color('danger')
                    ->visible(fn (User $record): bool => $record->access_revoked_at === null)
                    ->requiresConfirmation()
                    ->modalHeading(fn (User $record): string => 'Cabut akses '.$record->name.'?')
                    ->modalDescription('Akun ini langsung tidak bisa masuk panel dan semua sesi login-nya berakhir. Emailnya dihapus dari daftar penerima leads dan aksesnya ke Google Sheet dicabut. Akunnya tidak dihapus dan bisa dipulihkan.')
                    ->modalSubmitActionLabel('Ya, cabut akses')
                    ->action(function (User $record): void {
                        if ($refusal = AdminAccess::refusal($record, auth()->user())) {
                            Notification::make()->danger()->title('Tidak bisa dicabut')->body($refusal)->send();

                            return;
                        }

                        $result = AdminAccess::revoke($record);

                        Notification::make()->success()->title('Akses dicabut')
                            ->body($record->email.' tidak bisa masuk panel lagi.'.($result['recipient'] ? ' Dihapus dari penerima leads.' : ''))->send();

                        if ($result['sheet'] === true) {
                            Notification::make()->success()->title('Akses Google Sheet dicabut')->body($record->email.' tidak lagi bisa membuka riwayat leads di Google Sheet.')->send();
                        } elseif ($result['sheet'] === false) {
                            Notification::make()->warning()->persistent()->title('Akses Google Sheet belum dicabut')
                                ->body($record->email.' sudah tidak bisa masuk panel, tetapi aksesnya ke Google Sheet gagal dicabut otomatis. Cabut manual lewat tombol Bagikan (Share) di Google Sheet.')->send();
                        }
                    }),
                Action::make('restore')
                    ->label('Pulihkan akses')
                    ->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->access_revoked_at !== null)
                    ->requiresConfirmation()
                    ->modalDescription('Akun bisa masuk panel lagi. Alamat emailnya tidak otomatis kembali ke daftar penerima leads atau ke Google Sheet.')
                    ->action(function (User $record): void {
                        AdminAccess::restore($record);
                        Notification::make()->success()->title('Akses dipulihkan')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
