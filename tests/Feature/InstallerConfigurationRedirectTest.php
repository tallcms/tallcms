<?php

namespace Tests\Feature;

use App\Http\Controllers\InstallerController;
use App\Services\EnvironmentChecker;
use Illuminate\Http\RedirectResponse;
use Mockery;
use ReflectionProperty;
use Tests\TestCase;

class InstallerConfigurationRedirectTest extends TestCase
{
    public function test_configuration_redirects_to_environment_check_when_environment_is_not_ready(): void
    {
        $checker = Mockery::mock(EnvironmentChecker::class);
        $checker->shouldReceive('isReady')->once()->andReturn(false);

        $controller = new InstallerController;
        (new ReflectionProperty($controller, 'environmentChecker'))->setValue($controller, $checker);

        $response = $controller->configuration();

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(route('installer.environment'), $response->getTargetUrl());
        $this->assertSame(
            'Please resolve environment issues before proceeding',
            $response->getSession()?->get('error')
        );
    }
}
