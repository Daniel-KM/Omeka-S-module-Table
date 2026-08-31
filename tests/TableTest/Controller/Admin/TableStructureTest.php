<?php declare(strict_types=1);

namespace TableTest\Controller\Admin;

use CommonTest\AbstractHttpControllerTestCase;
use TableTest\TableTestTrait;

/**
 * Tests for the tree editor of the codes of a table.
 */
class TableStructureTest extends AbstractHttpControllerTestCase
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

    protected function createTreeTable(): \Table\Api\Representation\TableRepresentation
    {
        return $this->createTable([
            'o:title' => 'Places',
            'o:slug' => 'places',
            'o:is_associative' => true,
            'o:is_tree' => true,
            'o:codes' => [
                ['code' => 'eu', 'label' => 'Europe'],
                ['code' => 'fr', 'label' => 'France', 'parent' => 'eu'],
                ['code' => 'bzh', 'label' => 'Bretagne', 'parent' => 'fr'],
                ['code' => 'af', 'label' => 'Afrique'],
            ],
        ]);
    }

    /**
     * Get the id of a code from its code.
     */
    protected function codeId(\Table\Api\Representation\TableRepresentation $table, string $code): int
    {
        foreach ($table->codesEntities() as $id => $codeEntity) {
            if ($codeEntity->getCode() === $code) {
                return $id;
            }
        }
        $this->fail(sprintf('The code "%s" does not exist.', $code));
    }

    public function testStructureActionIsAccessible(): void
    {
        $this->createTreeTable();

        $this->dispatch('/admin/table/places/structure');
        $this->assertActionName('structure');
        $this->assertResponseStatusCode(200);
        $this->assertQuery('#jstree');
    }

    /**
     * A flat table has no structure to edit, so the page redirects.
     */
    public function testStructureActionRedirectsForFlatTable(): void
    {
        $this->createTable([
            'o:title' => 'Countries',
            'o:slug' => 'countries',
            'o:is_associative' => true,
            'o:codes' => [['code' => 'FR', 'label' => 'France']],
        ]);

        $this->dispatch('/admin/table/countries/structure');
        $this->assertResponseStatusCode(302);
    }

    public function testJstreeRequiresAjax(): void
    {
        $this->createTreeTable();

        $this->dispatch('/admin/table/places/jstree');
        $this->assertResponseStatusCode(404);
    }

    public function testJstreeReturnsTheTree(): void
    {
        $table = $this->createTreeTable();

        $this->dispatch('/admin/table/places/jstree', 'GET', [], true);
        $this->assertResponseStatusCode(200);

        $nodes = json_decode($this->getResponse()->getBody(), true);
        $this->assertIsArray($nodes);
        $this->assertCount(4, $nodes);

        $byId = [];
        foreach ($nodes as $node) {
            $byId[$node['id']] = $node;
        }

        $euId = (string) $this->codeId($table, 'eu');
        $frId = (string) $this->codeId($table, 'fr');
        $this->assertEquals('#', $byId[$euId]['parent']);
        $this->assertEquals('Europe', $byId[$euId]['text']);
        $this->assertEquals($euId, $byId[$frId]['parent']);
    }

    /**
     * Convert the data of jstree into a list of codes, like the controller.
     *
     * The post of the form itself is not testable here, because the session of
     * the csrf token is reset between two dispatches.
     */
    protected function jstreeToCodes(\Table\Api\Representation\TableRepresentation $table, array $structure): array
    {
        $method = new \ReflectionMethod(\Table\Controller\Admin\TableController::class, 'jstreeToCodes');
        $method->setAccessible(true);
        return $method->invoke(new \Table\Controller\Admin\TableController(), $table, $structure);
    }

    /**
     * Move "France" to the root and check the new hierarchy and positions.
     */
    public function testStructureIsUpdated(): void
    {
        $table = $this->createTreeTable();

        $euId = $this->codeId($table, 'eu');
        $frId = $this->codeId($table, 'fr');
        $bzhId = $this->codeId($table, 'bzh');
        $afId = $this->codeId($table, 'af');

        $jstree = [
            ['id' => (string) $euId, 'parent' => '#'],
            ['id' => (string) $frId, 'parent' => '#'],
            ['id' => (string) $bzhId, 'parent' => (string) $frId],
            ['id' => (string) $afId, 'parent' => '#'],
        ];

        $codes = $this->jstreeToCodes($table, $jstree);
        $this->api()->update('tables', $table->id(), ['o:codes' => $codes], [], ['isPartial' => true]);

        $table = $this->api()->read('tables', ['slug' => 'places'])->getContent();
        $this->assertNull($table->parentCode('fr'));
        $this->assertEquals('fr', $table->parentCode('bzh'));
        $this->assertEquals(['eu', 'fr', 'af'], $table->childrenCodes(null));

        $positions = [];
        foreach ($table->codesData() as $data) {
            $positions[$data['code']] = $data['position'];
        }
        $this->assertEquals([1, 2, 3], [$positions['eu'], $positions['fr'], $positions['af']]);
    }

    /**
     * A removed node removes its descendants.
     */
    public function testCodeIsRemovedWithItsDescendants(): void
    {
        $table = $this->createTreeTable();

        $euId = $this->codeId($table, 'eu');
        $frId = $this->codeId($table, 'fr');
        $bzhId = $this->codeId($table, 'bzh');
        $afId = $this->codeId($table, 'af');

        $jstree = [
            ['id' => (string) $euId, 'parent' => '#', 'data' => ['remove' => true]],
            ['id' => (string) $frId, 'parent' => (string) $euId],
            ['id' => (string) $bzhId, 'parent' => (string) $frId],
            ['id' => (string) $afId, 'parent' => '#'],
        ];

        $codes = $this->jstreeToCodes($table, $jstree);
        $this->assertEquals([['code' => 'af', 'label' => 'Afrique', 'parent' => null]], $codes);

        $this->api()->update('tables', $table->id(), ['o:codes' => $codes], [], ['isPartial' => true]);

        $table = $this->api()->read('tables', ['slug' => 'places'])->getContent();
        $this->assertEquals(1, $table->codeCount());
        $this->assertEquals(['af'], $table->childrenCodes(null));
    }

    /**
     * The structure is not updated without a valid csrf token.
     */
    public function testPostWithoutCsrfChangesNothing(): void
    {
        $table = $this->createTreeTable();
        $frId = $this->codeId($table, 'fr');

        $this->dispatch('/admin/table/places/structure', 'POST', [
            'jstree' => json_encode([['id' => (string) $frId, 'parent' => '#']]),
        ]);
        $this->assertResponseStatusCode(200);

        $table = $this->api()->read('tables', ['slug' => 'places'])->getContent();
        $this->assertEquals(4, $table->codeCount());
        $this->assertEquals('eu', $table->parentCode('fr'));
    }

    /**
     * A node of another table cannot be moved into this one.
     */
    public function testForeignCodeIsIgnored(): void
    {
        $table = $this->createTreeTable();
        $other = $this->createTable([
            'o:title' => 'Other',
            'o:slug' => 'other',
            'o:is_associative' => true,
            'o:is_tree' => true,
            'o:codes' => [['code' => 'xx', 'label' => 'Xx']],
        ]);

        $euId = $this->codeId($table, 'eu');
        $foreignId = $this->codeId($other, 'xx');

        $jstree = [
            ['id' => (string) $euId, 'parent' => '#'],
            ['id' => (string) $foreignId, 'parent' => (string) $euId],
        ];

        $codes = $this->jstreeToCodes($table, $jstree);
        $this->assertEquals([['code' => 'eu', 'label' => 'Europe', 'parent' => null]], $codes);

        $other = $this->api()->read('tables', ['slug' => 'other'])->getContent();
        $this->assertNull($other->parentCode('xx'));
        $this->assertEquals(1, $other->codeCount());
    }
}
