<?php declare(strict_types=1);

namespace TableTest\Controller\Admin;

use CommonTest\AbstractHttpControllerTestCase;
use TableTest\TableTestTrait;

/**
 * Tests for the text area of the codes in the form of a table.
 */
class TableEditFormTest extends AbstractHttpControllerTestCase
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

    protected function form(bool $isTree): \Table\Form\TableForm
    {
        return $this->getServiceLocator()->get('FormElementManager')
            ->get(\Table\Form\TableForm::class, ['is_tree' => $isTree]);
    }

    /**
     * A tree keeps the order of the lines, that is the order of the levels: a
     * code cannot be sorted before its parent.
     */
    public function testTreeKeepsTheOrderOfTheLines(): void
    {
        $form = $this->form(true);
        $form->setData([
            'o:title' => 'Places',
            'o:is_tree' => '1',
            'o:codes' => "eu = Europe = \nfr = France = eu\naf = Afrique = ",
        ]);
        $form->isValid();
        $data = $form->getData();

        $this->assertEquals(['eu', 'fr', 'af'], array_column($data['o:codes'], 'code'));
        $this->assertEquals([null, 'eu', null], array_column($data['o:codes'], 'parent'));
    }

    /**
     * A flat table is still ordered by code.
     */
    public function testFlatTableIsSorted(): void
    {
        $form = $this->form(false);
        $form->setData([
            'o:title' => 'Countries',
            'o:codes' => "fr = France\naf = Afrique",
        ]);
        $form->isValid();
        $data = $form->getData();

        $this->assertEquals(['af', 'fr'], array_column($data['o:codes'], 'code'));
    }

    /**
     * The text area of a tree has three columns and no position: the position
     * is rebuilt from the order of the lines.
     */
    public function testTextAreaOfTreeHasNoPosition(): void
    {
        $table = $this->createTable([
            'o:title' => 'Places',
            'o:slug' => 'places',
            'o:is_associative' => true,
            'o:is_tree' => true,
            'o:codes' => [
                ['code' => 'eu', 'label' => 'Europe'],
                ['code' => 'fr', 'label' => 'France', 'parent' => 'eu'],
            ],
        ]);

        $this->dispatch('/admin/table/' . $table->slug() . '/edit');
        $this->assertResponseStatusCode(200);

        $body = $this->getResponse()->getBody();
        $matches = [];
        preg_match('~<textarea[^>]*id="o-codes"[^>]*>(.*?)</textarea>~s', $body, $matches);
        $this->assertNotEmpty($matches);

        $lines = array_values(array_filter(array_map('trim', explode("\n", html_entity_decode($matches[1])))));
        $this->assertEquals(['eu = Europe =', 'fr = France = eu'], array_map('rtrim', $lines));
    }
}
