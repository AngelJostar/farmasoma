<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SetAccount extends Command
{
    protected $signature = 'farmasoma:account {username} {--password=} {--role=superadmin}';

    protected $description = 'Crea o restablece una cuenta nativa de Farmasoma.';

    public function handle(): int
    {
        $username = Str::lower(trim($this->argument('username')));
        $password = $this->option('password') ?: $this->secret('Nueva contraseña (mínimo 12 caracteres)');
        if (! preg_match('/^[a-z0-9_-]{1,160}$/', $username) || strlen($password ?? '') < 12 || ! isset(User::ROLES[$this->option('role')])) {
            $this->error('Revisa usuario, rol y longitud de la contraseña.');

            return self::FAILURE;
        }
        $user = User::firstOrNew(['username' => $username]);
        $user->fill(['name' => $user->name ?: $username, 'email' => $user->email ?: $username.'@farmasoma.local', 'password' => $password, 'role' => $this->option('role'), 'active' => true])->save();
        $this->info('Cuenta lista: '.$username);

        return self::SUCCESS;
    }
}
