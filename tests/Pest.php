<?php

use Digitalku\Core\Access\PermissionRegistry;
use Digitalku\Modules\Feeder\Tests\Fixtures\User;
use Digitalku\Modules\Feeder\Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/** @param  list<string>  $roles */
function feederUser(array $roles = [PermissionRegistry::ADMIN]): User
{
    static $n = 0;
    $n++;
    app(PermissionRegistry::class)->sync();
    $user = User::create(['name' => 'User '.$n, 'username' => 'user'.$n, 'email' => "user{$n}@x.test", 'password' => 'Secret123']);
    $user->assignRole($roles);
    $user->enableTwoFactor('totp', ['aaaaa-bbbbb'], 'JBSWY3DPEHPK3PXP');

    return $user;
}

function feederConfigure(): void
{
    settings()->set('feeder.connection.url', 'http://feeder.test:3003');
    settings()->set('feeder.connection.username', 'pt-user');
    settings()->set('feeder.connection.password', 'Rahasia-123');
}
