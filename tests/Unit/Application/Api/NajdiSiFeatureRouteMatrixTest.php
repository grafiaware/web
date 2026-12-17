<?php

declare(strict_types=1);

namespace Test\Unit\Application\Api;

use Application\Api\ModuleRouteCatalogs;
use Application\Api\RouteCatalogWiring;
use Application\Api\RouteDefinition;
use Application\DeployComposition;
use Application\Feature\FeatureFlags;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pes\Router\Resource\ResourceInterface;
use Pes\Router\Resource\ResourceRegistryInterface;
use Pes\Router\RouteSegmentGenerator;
use Psr\Container\ContainerInterface;
use Site\NajdiSi\ConfigurationFeatures;

/**
 * Matice: každý klíč vp.* z ConfigurationFeatures × RouteCatalog NajdiSi / Events.
 * Vypnutý feature neregistruje routu (wiring přeskočí definici → router 404).
 */
final class NajdiSiFeatureRouteMatrixTest extends TestCase
{
    private const HTTP_METHODS = ['GET', 'POST', 'PUT', 'DELETE'];

    public function testEveryCatalogFeatureKeyIsDeclaredInConfigurationFeatures(): void
    {
        $declared = array_keys(ConfigurationFeatures::features());
        foreach ($this->najdiSiDefinitions() as $def) {
            if ($def->feature === null) {
                continue;
            }
            $this->assertContains(
                $def->feature,
                $declared,
                $def->httpMethod . ' ' . $def->urlPattern . ' používá neznámý přepínač ' . $def->feature
            );
        }
    }

    public function testEventsCatalogFeatureKeysAreDeclared(): void
    {
        $declared = array_keys(ConfigurationFeatures::features());
        foreach (ModuleRouteCatalogs::all()[ModuleRouteCatalogs::EVENTS]::definitions() as $def) {
            if ($def->feature === null) {
                continue;
            }
            $this->assertContains($def->feature, $declared, $def->urlPattern);
        }
    }

    public function testAllNajdiSiFeaturesOffRegistersOnlyUnfeaturedRoutes(): void
    {
        $defs = $this->najdiSiDefinitions();
        $unfeatured = $this->countUnfeatured($defs);
        $registered = $this->wireCount($defs, new FeatureFlags(ConfigurationFeatures::features()));

        $this->assertSame($unfeatured, $registered);
        $this->assertGreaterThan(0, $unfeatured);
        $this->assertLessThan(count($defs), $registered);
    }

    public function testAllEventsFeaturesOffRegistersOnlyUnfeaturedRoutes(): void
    {
        $defs = ModuleRouteCatalogs::all()[ModuleRouteCatalogs::EVENTS]::definitions();
        $unfeatured = $this->countUnfeatured($defs);
        $flags = [];
        foreach (array_keys(ConfigurationFeatures::features()) as $key) {
            $flags[$key] = false;
        }
        $registered = $this->wireCount($defs, new FeatureFlags($flags));

        $this->assertSame($unfeatured, $registered);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function featureKeysProvider(): array
    {
        $out = [];
        foreach (array_keys(ConfigurationFeatures::features()) as $key) {
            $out[$key] = [$key];
        }

        return $out;
    }

    #[DataProvider('featureKeysProvider')]
    public function testDisabledFeatureDoesNotRegisterNajdiSiRoutes(string $feature): void
    {
        $defs = $this->najdiSiDefinitions();
        $featured = $this->definitionsForFeature($defs, $feature);
        $allOff = $this->allOffFlags();

        $offCount = $this->wireCount($defs, new FeatureFlags($allOff));
        $this->assertSame($this->countUnfeatured($defs), $offCount);

        $onlyThis = $allOff;
        $onlyThis[$feature] = true;
        $onCount = $this->wireCount($defs, new FeatureFlags($onlyThis));

        if ($featured === []) {
            $this->assertSame(
                $offCount,
                $onCount,
                "Klíč {$feature} nemá routu v katalozích NajdiSi (šablona/kontrolér) — počet rout se nesmí změnit."
            );

            return;
        }

        $this->assertSame(
            $offCount + count($featured),
            $onCount,
            "Zapnutí {$feature} musí zaregistrovat právě jeho routy."
        );
        $this->assertSame(
            $offCount,
            $this->wireCount($defs, new FeatureFlags($allOff)),
            "Vypnutý {$feature} nesmí zaregistrovat své routy."
        );
    }

    #[DataProvider('featureKeysProvider')]
    public function testDisabledFeatureDoesNotRegisterEventsRoutes(string $feature): void
    {
        $defs = ModuleRouteCatalogs::all()[ModuleRouteCatalogs::EVENTS]::definitions();
        $featured = $this->definitionsForFeature($defs, $feature);
        $allOff = $this->allOffFlags();

        $offCount = $this->wireCount($defs, new FeatureFlags($allOff));
        $onlyThis = $allOff;
        $onlyThis[$feature] = true;
        $onCount = $this->wireCount($defs, new FeatureFlags($onlyThis));

        if ($featured === []) {
            $this->assertSame($offCount, $onCount, "Events: {$feature} bez routy.");

            return;
        }

        $this->assertSame($offCount + count($featured), $onCount, "Events: zapnutí {$feature}.");
        foreach ($featured as $def) {
            $this->assertSame($feature, $def->feature);
        }
    }

    public function testEnabledFeatureDoesNotRegisterOtherFeatureRoutes(): void
    {
        $defs = $this->najdiSiDefinitions();
        $allOff = $this->allOffFlags();
        $lotteryOnly = $allOff;
        $lotteryOnly['vp.losovani'] = true;

        $count = $this->wireCount($defs, new FeatureFlags($lotteryOnly));
        $expected = $this->countUnfeatured($defs) + count($this->definitionsForFeature($defs, 'vp.losovani'));
        $this->assertSame($expected, $count);

        $programRoutes = $this->definitionsForFeature($defs, 'vp.program');
        $this->assertNotSame([], $programRoutes);
        $this->assertSame(
            $this->countUnfeatured($defs),
            $this->wireCount($defs, new FeatureFlags($allOff))
        );
    }

    public function testStringTrueDoesNotEnableFeatureRoutes(): void
    {
        $defs = ModuleRouteCatalogs::all()[ModuleRouteCatalogs::EVENTS]::definitions();
        $flags = $this->allOffFlags();
        $flags['vp.losovani'] = 'true';
        $this->assertSame(
            $this->countUnfeatured($defs),
            $this->wireCount($defs, new FeatureFlags($flags))
        );
    }

    /**
     * @return list<RouteDefinition>
     */
    private function najdiSiDefinitions(): array
    {
        $ids = DeployComposition::forSite('NajdiSi')->apiModuleIds();
        $defs = [];
        foreach (ModuleRouteCatalogs::catalogClasses($ids) as $class) {
            foreach ($class::definitions() as $def) {
                $defs[] = $def;
            }
        }

        return $defs;
    }

    /**
     * @param list<RouteDefinition> $defs
     * @return list<RouteDefinition>
     */
    private function definitionsForFeature(array $defs, string $feature): array
    {
        return array_values(array_filter(
            $defs,
            static fn (RouteDefinition $def): bool => $def->feature === $feature
        ));
    }

    /**
     * @param list<RouteDefinition> $defs
     */
    private function countUnfeatured(array $defs): int
    {
        $n = 0;
        foreach ($defs as $def) {
            if ($def->feature === null) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * @return array<string, bool>
     */
    private function allOffFlags(): array
    {
        $flags = [];
        foreach (array_keys(ConfigurationFeatures::features()) as $key) {
            $flags[$key] = false;
        }

        return $flags;
    }

    /**
     * @param list<RouteDefinition> $definitions
     */
    private function wireCount(array $definitions, FeatureFlags $features): int
    {
        $generator = $this->generator();
        RouteCatalogWiring::wire(
            $generator,
            $this->createStub(ContainerInterface::class),
            $definitions,
            self::HTTP_METHODS,
            $features
        );

        return count(iterator_to_array($generator));
    }

    private function generator(): RouteSegmentGenerator
    {
        $registry = $this->createStub(ResourceRegistryInterface::class);
        $registry->method('hasHttpMethod')->willReturn(true);
        $registry->method('hasUrlPattern')->willReturn(true);
        $registry->method('getResource')->willReturn($this->createStub(ResourceInterface::class));

        return new RouteSegmentGenerator($registry);
    }
}
