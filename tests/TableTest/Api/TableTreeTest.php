<?php declare(strict_types=1);

namespace TableTest\Api;

use CommonTest\AbstractHttpControllerTestCase;
use Omeka\Api\Exception\ValidationException;
use TableTest\TableTestTrait;

/**
 * Tests for the tables managed as a tree of codes.
 */
class TableTreeTest extends AbstractHttpControllerTestCase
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
            'o:is_associative' => true,
            'o:is_tree' => true,
            'o:codes' => [
                ['code' => 'eu', 'label' => 'Europe'],
                ['code' => 'fr', 'label' => 'France', 'parent' => 'eu'],
                ['code' => 'bzh', 'label' => 'Bretagne', 'parent' => 'fr'],
                ['code' => 'de', 'label' => 'Allemagne', 'parent' => 'eu'],
                ['code' => 'af', 'label' => 'Afrique'],
            ],
        ]);
    }

    public function testCreateTreeTable(): void
    {
        $table = $this->createTreeTable();

        $this->assertTrue($table->isTree());
        $this->assertEquals(5, $table->codeCount());
        $this->assertTrue($table->jsonSerialize()['o:is_tree']);
    }

    public function testHierarchy(): void
    {
        $table = $this->createTreeTable();

        $this->assertNull($table->parentCode('eu'));
        $this->assertEquals('fr', $table->parentCode('bzh'));
        $this->assertEquals(['fr', 'de'], $table->childrenCodes('eu'));
        $this->assertEquals(['eu', 'af'], $table->childrenCodes(null));
        $this->assertEquals(['eu', 'fr'], $table->ascendantCodes('bzh'));
        $this->assertEquals(['eu', 'fr', 'bzh'], $table->ascendantCodesOrSelf('bzh'));
    }

    public function testAscendance(): void
    {
        $table = $this->createTreeTable();

        $this->assertEquals('Europe > France > Bretagne', $table->ascendanceFromCode('bzh'));
        $this->assertEquals('Europe', $table->ascendanceFromCode('eu'));
    }

    public function testFlatTree(): void
    {
        $table = $this->createTreeTable();

        $levels = [];
        foreach ($table->flatTree() as $data) {
            $levels[] = $data['level'] . ':' . $data['code'];
        }
        $this->assertEquals(['0:eu', '1:fr', '2:bzh', '1:de', '0:af'], $levels);
    }

    /**
     * The position orders the codes inside their level, and it is continuous.
     */
    public function testPositions(): void
    {
        $table = $this->createTreeTable();

        $positions = [];
        foreach ($table->codesData() as $data) {
            $positions[$data['code']] = $data['position'];
        }
        $this->assertEquals(1, $positions['eu']);
        $this->assertEquals(2, $positions['af']);
        $this->assertEquals(1, $positions['fr']);
        $this->assertEquals(2, $positions['de']);
    }

    public function testUnknownParentIsInvalid(): void
    {
        $this->expectException(ValidationException::class);
        $this->createTable([
            'o:title' => 'Bad parent',
            'o:is_associative' => true,
            'o:is_tree' => true,
            'o:codes' => [
                ['code' => 'fr', 'label' => 'France', 'parent' => 'unknown'],
            ],
        ]);
    }

    public function testCycleIsInvalid(): void
    {
        $this->expectException(ValidationException::class);
        $this->createTable([
            'o:title' => 'Cycle',
            'o:is_associative' => true,
            'o:is_tree' => true,
            'o:codes' => [
                ['code' => 'a', 'label' => 'A', 'parent' => 'b'],
                ['code' => 'b', 'label' => 'B', 'parent' => 'a'],
            ],
        ]);
    }

    /**
     * A flat table is not impacted by the support of trees.
     */
    public function testFlatTableHasNoHierarchy(): void
    {
        $table = $this->createAssociativeTable('Countries', [
            'FR' => 'France',
            'DE' => 'Germany',
        ]);

        $this->assertFalse($table->isTree());
        $this->assertEquals([], $table->flatTree());
        $this->assertNull($table->parentCode('FR'));
        $this->assertArrayNotHasKey('parent', $table->codesData()[0]);
    }
}
