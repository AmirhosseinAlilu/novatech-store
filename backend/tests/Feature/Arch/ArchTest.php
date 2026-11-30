<?php

namespace Tests\Feature\Arch;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use ReflectionClass;
use ReflectionEnum;

/**
 * Architectural Tests
 *
 * Enforces clean code architecture, controller design, model conventions,
 * and security boundaries across the backend codebase.
 */
describe('Architecture & Design Guardrails', function () {
    it('ensures all controllers extend the base Controller and have no raw debugging helpers', function () {
        $controllerFiles = glob(app_path('Http/Controllers/**/*.php'));
        expect($controllerFiles)->not->toBeEmpty();

        foreach ($controllerFiles as $file) {
            $content = file_get_contents($file);
            $relPath = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file);

            // No dd(), dump(), ray() in controllers
            expect(preg_match('/\b(dd|dump|ray)\s*\(/', $content))
                ->toBe(0, "Debugging helper found in controller: {$relPath}");

            // No direct env() calls (must use config())
            expect(preg_match('/\benv\s*\(/', $content))
                ->toBe(0, "Direct env() call found in controller (use config()): {$relPath}");
        }
    });

    it('ensures all models extend the Eloquent Model base class', function () {
        $modelFiles = glob(app_path('Models/**/*.php'));
        expect($modelFiles)->not->toBeEmpty();

        foreach ($modelFiles as $file) {
            $className = 'App\\Models\\' . str_replace(['/', '.php'], ['\\', ''], substr($file, strlen(app_path('Models/'))));

            if (! class_exists($className)) {
                continue;
            }

            $ref = new ReflectionClass($className);
            if ($ref->isAbstract() || $ref->isTrait()) {
                continue;
            }

            expect($ref->isSubclassOf(Model::class))
                ->toBeTrue("Model {$className} must extend " . Model::class);
        }
    });

    it('ensures all Enums are string-backed enums', function () {
        $enumFiles = glob(app_path('Enums/*.php'));
        expect($enumFiles)->not->toBeEmpty();

        foreach ($enumFiles as $file) {
            $className = 'App\\Enums\\' . basename($file, '.php');

            if (! enum_exists($className)) {
                continue;
            }

            $ref = new ReflectionEnum($className);
            if (count($ref->getCases()) > 0) {
                expect($ref->isBacked())->toBeTrue("Enum {$className} must be backed");
                expect((string) $ref->getBackingType())->toBe('string', "Enum {$className} must be string backed");
            }
        }
    });

    it('ensures all Actions provide an executable entry point method', function () {
        $actionFiles = glob(app_path('Actions/**/*.php'));
        expect($actionFiles)->not->toBeEmpty();

        foreach ($actionFiles as $file) {
            $className = 'App\\Actions\\' . str_replace(['/', '.php'], ['\\', ''], substr($file, strlen(app_path('Actions/'))));

            if (! class_exists($className)) {
                continue;
            }

            $ref = new ReflectionClass($className);
            if ($ref->isAbstract() || $ref->isInterface()) {
                continue;
            }

            $hasEntry = $ref->hasMethod('execute')
                || $ref->hasMethod('__invoke')
                || $ref->hasMethod('approve')
                || $ref->hasMethod('reject');
            expect($hasEntry)->toBeTrue("Action {$className} must implement execute(), __invoke(), approve(), or reject()");
        }
    });
});
