<?php declare(strict_types=1);

namespace Table\Form;

use Common\Form\Element as CommonElement;
use Laminas\Form\Element;
use Laminas\Form\Form;
use Laminas\I18n\Translator\TranslatorAwareInterface;
use Laminas\I18n\Translator\TranslatorAwareTrait;
use Table\Api\Adapter\TableAdapter;

class TableForm extends Form implements TranslatorAwareInterface
{
    use TranslatorAwareTrait;

    /**
     * @var \Table\Api\Adapter\TableAdapter
     */
    protected $apiAdapterTable;

    public function init(): void
    {
        // The parent of a code is editable only when the table is a tree, so a
        // flat table keeps a list of two columns.
        $isTree = (bool) $this->getOption('is_tree');

        $this
            ->setAttribute('id', 'table-form')
            ->add([
                'name' => 'o:title',
                'type' => Element\Text::class,
                'options' => [
                    'label' => 'Title', // @translate
                ],
                'attributes' => [
                    'id' => 'o-title',
                    'required' => true,
                ],
            ])
            ->add([
                'name' => 'o:slug',
                'type' => Element\Text::class,
                'options' => [
                    'label' => 'Slug', // @translate
                ],
                'attributes' => [
                    'id' => 'o-slug',
                    'required' => false,
                ],
            ])
            ->add([
                'name' => 'o:is_associative',
                'type' => CommonElement\OptionalRadio::class,
                'options' => [
                    'label' => 'Manage multiple labels by code', // @translate
                    'value_options' => [
                        '0' => 'Yes', // @translate
                        '1' => 'No', // @translate
                    ],
                ],
                'attributes' => [
                    'id' => 'o-is-associative',
                    'required' => false,
                    'value' => '0',
                ],
            ])
            ->add([
                'name' => 'o:is_tree',
                'type' => CommonElement\OptionalRadio::class,
                'options' => [
                    'label' => 'Manage codes flat or as a tree', // @translate
                    'value_options' => [
                        '0' => 'Flat', // @translate
                        '1' => 'Tree', // @translate
                    ],
                ],
                'attributes' => [
                    'id' => 'o-is-tree',
                    'required' => false,
                    'value' => '0',
                ],
            ])
            ->add([
                'name' => 'o:lang',
                'type' => Element\Text::class,
                'options' => [
                    'label' => 'Language', // @translate
                ],
                'attributes' => [
                    'id' => 'o-lang',
                    'required' => false,
                ],
            ])
            ->add([
                'name' => 'o:source',
                'type' => Element\Text::class,
                'options' => [
                    'label' => 'Source (generally a url)', // @translate
                ],
                'attributes' => [
                    'id' => 'o-source',
                    'required' => false,
                ],
            ])
            ->add([
                'name' => 'o:comment',
                'type' => Element\Text::class,
                'options' => [
                    'label' => 'Comment', // @translate
                ],
                'attributes' => [
                    'id' => 'o-comment',
                    'required' => false,
                ],
            ])
            ->add([
                'name' => 'o:codes',
                'type' => CommonElement\DataTextarea::class,
                'options' => [
                    'label' => $isTree
                        ? 'List of code, label and parent code separated by "=". The order of the lines is the order of the codes.' // @translate
                        : 'List of code and label separated by "="', // @translate
                    'data_options' => $isTree
                        ? ['code' => null, 'label' => null, 'parent' => null]
                        : ['code' => null, 'label' => null],
                ],
                'attributes' => [
                    'id' => 'o-codes',
                    'rows' => '20',
                ],
            ])
        ;

        $inputFilter = $this->getInputFilter();
        $inputFilter
            ->add([
                'name' => 'o:codes',
                'required' => false,
                'filters' => [
                    [
                        'name' => \Laminas\Filter\Callback::class,
                        'options' => [
                            // The codes of a tree keep the order of the lines,
                            // that is the order of the levels and the positions.
                            'callback' => fn ($codes) => is_array($codes)
                                ? $this->apiAdapterTable->cleanListOfCodesAndLabels($codes, $isTree)
                                : $codes,
                        ],
                    ],
                ],
            ]);
    }

    public function setApiAdapterTable(TableAdapter $apiAdapterTable): self
    {
        $this->apiAdapterTable = $apiAdapterTable;
        return $this;
    }
}
