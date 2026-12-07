<?php declare(strict_types=1);

namespace TableTest\DataType;

use CommonTest\AbstractHttpControllerTestCase;
use TableTest\TableTestTrait;

/**
 * Tests for the table:<base> data type registration and validation.
 */
class TableDataTypeTest extends AbstractHttpControllerTestCase
{
    use TableTestTrait;

    public function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function tearDown(): void
    {
        $this->cleanupTables();
        parent::tearDown();
    }

    public function testDataTypeIsRegisteredWhenTableExists(): void
    {
        $this->createTable([
            'o:title' => 'Type registered',
            'o:slug' => 'type-registered',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'a', 'label' => 'A']],
        ]);
        $manager = $this->getServiceLocator()->get('Omeka\DataTypeManager');
        $this->assertContains('table:type-registered', $manager->getRegisteredNames());
    }

    public function testDataTypeUsesBaseForSiblings(): void
    {
        $this->createTable([
            'o:title' => 'EN side',
            'o:slug' => 'shared-base-eng',
            'o:lang' => 'eng',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'a', 'label' => 'Alpha']],
        ]);
        $this->createTable([
            'o:title' => 'FR side',
            'o:slug' => 'shared-base-fra',
            'o:lang' => 'fra',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'a', 'label' => 'Alpha (fr)']],
        ]);
        $manager = $this->getServiceLocator()->get('Omeka\DataTypeManager');
        $names = $manager->getRegisteredNames();
        $this->assertContains('table:shared-base', $names);
        $this->assertNotContains('table:shared-base-eng', $names);
        $this->assertNotContains('table:shared-base-fra', $names);
    }

    public function testIsValidAcceptsKnownCode(): void
    {
        $this->createTable([
            'o:title' => 'Valid codes',
            'o:slug' => 'valid-codes',
            'o:is_associative' => true,
            'o:codes' => [
                ['code' => 'fra', 'label' => 'French'],
                ['code' => 'eng', 'label' => 'English'],
            ],
        ]);
        $manager = $this->getServiceLocator()->get('Omeka\DataTypeManager');
        $dataType = $manager->get('table:valid-codes');
        $this->assertTrue($dataType->isValid(['@value' => 'fra']));
        $this->assertFalse($dataType->isValid(['@value' => 'xxx']));
        $this->assertFalse($dataType->isValid(['@value' => '']));
    }

    public function testLabelsAreReadWithoutQueryByValue(): void
    {
        $this->createTable([
            'o:slug' => 'zzlang',
            'o:title' => 'Zz languages',
            'o:lang' => 'en',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'fr', 'label' => 'French'], ['code' => 'de', 'label' => 'German']],
        ]);
        $this->createTable([
            'o:slug' => 'zzlang-fr',
            'o:title' => 'Zz langues',
            'o:lang' => 'fr',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'fr', 'label' => 'Français'], ['code' => 'de', 'label' => 'Allemand']],
        ]);

        $services = $this->getServiceLocator();
        // The language of the interface is French.
        $dataType = new class('zzlang', $this->api()) extends \Table\DataType\Table {
            protected function resolveLangCandidates(\Laminas\View\Renderer\PhpRenderer $view): array
            {
                return ['fr'];
            }
        };
        $view = $services->get('ViewRenderer');
        $labelFor = new \ReflectionMethod($dataType, 'labelFor');
        $labelFor->setAccessible(true);

        $this->assertSame('Français', $labelFor->invoke($dataType, 'fr', $view));

        // The next labels are read without query.
        $logger = new class implements \Doctrine\DBAL\Logging\SQLLogger {
            public $count = 0;

            public function startQuery($sql, ?array $params = null, ?array $types = null)
            {
                ++$this->count;
            }

            public function stopQuery()
            {
            }
        };
        $configuration = $services->get('Omeka\Connection')->getConfiguration();
        $configuration->setSQLLogger($logger);
        for ($i = 0; $i < 50; $i++) {
            $this->assertSame('Allemand', $labelFor->invoke($dataType, 'de', $view));
        }
        $configuration->setSQLLogger(null);
        $this->assertSame(0, $logger->count);
    }

    public function testCacheIsResetWhenATableIsSaved(): void
    {
        $table = $this->createTable([
            'o:slug' => 'zzreset',
            'o:title' => 'Zz reset',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'a', 'label' => 'Alpha']],
        ]);
        $this->assertNotNull(\Table\DataType\Table::tableForBase($this->api(), 'zzreset'));
        $this->assertNull(\Table\DataType\Table::tableForBase($this->api(), 'zzother'));

        $this->api()->update('tables', $table->id(), ['o:slug' => 'zzother'], [], ['isPartial' => true]);
        $this->assertNotNull(\Table\DataType\Table::tableForBase($this->api(), 'zzother'));
        $this->assertNull(\Table\DataType\Table::tableForBase($this->api(), 'zzreset'));
    }
}
