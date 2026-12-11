<?php
declare(strict_types=1);
namespace Tests\Integration;

use App\Infrastructure\Bootstrap;
use App\Infrastructure\Http\Request;
use App\Infrastructure\Http\Router;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DocumentRetirementTest extends TestCase
{
    public static function retiredRoutes(): array
    {
        return [
            ['POST','/api/documents/export'], ['POST','/api/documents/test-ocr'],
            ['GET','/api/documents'], ['POST','/api/documents'], ['GET','/api/documents/1'],
            ['DELETE','/api/documents/1'], ['GET','/api/patients/1/documents'],
        ];
    }

    #[DataProvider('retiredRoutes')]
    public function testRetiredRouteReturnsNotFound(string $method, string $path): void
    {
        $router = Bootstrap::createContainer(':memory:')->get(Router::class);
        self::assertSame(404, $router->dispatch(new Request($method, $path))->getStatusCode());
    }
}
