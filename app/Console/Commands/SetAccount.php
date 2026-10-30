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
        $password = $this->option('password') ?: $this->secret('Nueva contraseña (mínimo '.User::MIN_PASSWORD_LENGTH.' caracteres)');
        if (! preg_match('/^[a-z0-9_-]{1,160}$/', $username) || mb_strlen($password ?? '') < User::MIN_PASSWORD_LENGTH || ! isset(User::ROLES[$this->option('role')])) {
            $this->error('Revisa usuario y rol. La contraseña debe tener al menos '.User::MIN_PASSWORD_LENGTH.' caracteres.');

            return self::FAILURE;
        }
        $user = User::firstOrNew(['username' => $username]);
        $user->fill(['name' => $user->name ?: $username, 'email' => $user->email ?: $username.'@farmasoma.local', 'password' => $password, 'role' => $this->option('role'), 'active' => true])->save();
        $this->info('Cuenta lista: '.$username);

        return self::SUCCESS;
    }
}
