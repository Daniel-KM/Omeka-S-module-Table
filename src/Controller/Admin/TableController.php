<?php declare(strict_types=1);

namespace Table\Controller\Admin;

use Common\Stdlib\PsrMessage;
use Laminas\Mvc\Controller\AbstractActionController;
use Laminas\View\Model\JsonModel;
use Laminas\View\Model\ViewModel;
use Omeka\Mvc\Exception\NotFoundException;
use Omeka\Form\ConfirmForm;
use Table\Api\Representation\TableRepresentation;
use Table\Form\TableForm;

/**
 * Adapted from Omeka controllers.
 */
class TableController extends AbstractActionController
{
    public function indexAction()
    {
        $params = $this->params()->fromRoute();
        $params['action'] = 'browse';
        return $this->forward()->dispatch(__CLASS__, $params);
    }

    public function browseAction()
    {
        $this->browse()->setDefaults('tables');
        $response = $this->api()->search('tables', $this->params()->fromQuery());
        $this->paginator($response->getTotalResults());

        // Set the return query for batch actions. Note that we remove the page
        // from the query because there's no assurance that the page will return
        // results once changes are made.
        $returnQuery = $this->params()->fromQuery();
        unset($returnQuery['page']);

        $formDeleteSelected = $this->getForm(ConfirmForm::class);
        $formDeleteSelected->setAttribute('action', $this->url()->fromRoute(null, ['action' => 'batch-delete'], ['query' => $returnQuery], true));
        $formDeleteSelected->setAttribute('id', 'confirm-delete-selected');
        $formDeleteSelected->setButtonLabel('Confirm Delete'); // @translate

        $formDeleteAll = $this->getForm(ConfirmForm::class);
        $formDeleteAll->setAttribute('action', $this->url()->fromRoute(null, ['action' => 'batch-delete-all'], ['query' => $returnQuery], true));
        $formDeleteAll->setAttribute('id', 'confirm-delete-all');
        $formDeleteAll->setButtonLabel('Confirm Delete'); // @translate
        $formDeleteAll->get('submit')->setAttribute('disabled', true);

        $tables = $response->getContent();

        return new ViewModel([
            'tables' => $tables,
            'resources' => $tables,
            'formDeleteSelected' => $formDeleteSelected,
            'formDeleteAll' => $formDeleteAll,
            'returnQuery' => $returnQuery,
        ]);
    }

    public function showAction()
    {
        $table = $this->getTableFromRoute();
        return new ViewModel([
            'table' => $table,
            'resource' => $table,
        ]);
    }

    public function showDetailsAction()
    {
        $table = $this->getTableFromRoute();

        $linkTitle = (bool) $this->params()->fromQuery('link-title', true);

        $view = new ViewModel([
            'table' => $table,
            'resource' => $table,
            'linkTitle' => $linkTitle,
        ]);
        $view->setTerminal(true);
        return $view;
    }

    public function addAction()
    {
        // The column of the parent codes is displayed only for a tree, so the
        // form is built with the value of the post when it exists.
        $isTree = !empty($this->params()->fromPost('o:is_tree'));

        /** @var \Table\Form\TableForm $form */
        $form = $this->getForm(TableForm::class, ['is_tree' => $isTree]);
        $form
            ->setAttribute('action', $this->url()->fromRoute(null, [], true))
            ->setAttribute('enctype', 'multipart/form-data')
            ->setAttribute('id', 'add-table');

        if ($this->getRequest()->isPost()) {
            $post = $this->params()->fromPost();
            $form->setData($post);
            if ($form->isValid()) {
                $data = $form->getData();
                $response = $this->api($form)->create('tables', $data);
                if ($response) {
                    /** @var \Table\Api\Representation\TableRepresentation $table */
                    $table = $response->getContent();
                    $message = new PsrMessage(
                        'Table successfully created. {link}Add another table?{link_end}', // @translate
                        [
                            'link' => sprintf('<a href="%s">', htmlspecialchars($this->url()->fromRoute(null, [], true))),
                            'link_end' => '</a>',
                        ]
                    );
                    $message->setEscapeHtml(false);
                    $this->messenger()->addSuccess($message);
                    return $this->redirect()->toUrl($table->url());
                }
            } else {
                $this->messenger()->addFormErrors($form);
            }
        }

        return new ViewModel([
            'form' => $form,
        ]);
    }

    public function editAction()
    {
        $table = $this->getTableFromRoute();

        $data = $table->jsonSerialize();
        $data['o:codes'] = $table->isTree()
            ? $this->codesForTreeForm($table)
            : $table->codesData();

        $isTree = $this->getRequest()->isPost()
            ? !empty($this->params()->fromPost('o:is_tree'))
            : $table->isTree();

        /** @var \Table\Form\TableForm $form */
        $form = $this->getForm(TableForm::class, ['is_tree' => $isTree]);
        $form
            ->setAttribute('action', $this->url()->fromRoute(null, [], true))
            ->setAttribute('enctype', 'multipart/form-data')
            ->setAttribute('id', 'edit-table')
            ->setData($data)
        ;

        if ($this->getRequest()->isPost()) {
            $post = $this->params()->fromPost();
            $form->setData($post);
            if ($form->isValid()) {
                $data = $form->getData();
                $response = $this->api($form)->update('tables', ['id' => $table->id()], $data);
                if ($response) {
                    $table = $response->getContent();
                    $this->messenger()->addSuccess('Table successfully updated.'); // @translate
                    return $this->redirect()->toUrl($table->url());
                }
            } else {
                $this->messenger()->addFormErrors($form);
            }
        }

        return new ViewModel([
            'form' => $form,
            'table' => $table,
            'resource' => $table,
        ]);
    }

    public function deleteConfirmAction()
    {
        $table = $this->getTableFromRoute();

        $linkTitle = (bool) $this->params()->fromQuery('link-title', true);

        $view = new ViewModel([
            'table' => $table,
            'resource' => $table,
            'linkTitle' => $linkTitle,
            'resourceLabel' => 'table', // @translate
            'partialPath' => 'table/admin/table/show-details',
        ]);
        $view
            ->setTemplate('common/delete-confirm-details')
            ->setTerminal(true);
        return $view;
    }

    public function deleteAction()
    {
        if ($this->getRequest()->isPost()) {
            $form = $this->getForm(ConfirmForm::class);
            $form->setData($this->getRequest()->getPost());
            if ($form->isValid()) {
                $slug = $this->params('slug');
                $response = $this->api($form)->delete('tables', is_numeric($slug) ? ['id' => $slug] : ['slug' => $slug]);
                if ($response) {
                    $this->messenger()->addSuccess('Table successfully deleted.'); // @translate
                }
            } else {
                $this->messenger()->addFormErrors($form);
            }
        }
        return $this->redirect()->toRoute(
            'admin/table',
            ['action' => 'browse'],
            true
        );
    }

    public function batchDeleteAction()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->redirect()->toRoute('admin/table', ['action' => 'browse'], true);
        }

        $returnQuery = $this->params()->fromQuery();
        $resourceIds = $this->params()->fromPost('resource_ids', []);
        if (!$resourceIds) {
            $this->messenger()->addError('You must select at least one table to batch delete.'); // @translate
            return $this->redirect()->toRoute('admin/table', ['action' => 'browse'], ['query' => $returnQuery], true);
        }

        $form = $this->getForm(ConfirmForm::class);
        $form->setData($this->getRequest()->getPost());
        if ($form->isValid()) {
            $response = $this->api($form)->batchDelete('tables', $resourceIds, [], ['continueOnError' => true]);
            if ($response) {
                $this->messenger()->addSuccess('Tables successfully deleted.'); // @translate
            }
        } else {
            $this->messenger()->addFormErrors($form);
        }
        return $this->redirect()->toRoute('admin/table', ['action' => 'browse'], ['query' => $returnQuery], true);
    }

    public function batchDeleteAllAction()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->redirect()->toRoute('admin/table', ['action' => 'browse'], true);
        }

        // Derive the query, removing limiting and sorting params.
        $rawQuery = $this->params()->fromPost('query', '');
        $query = is_string($rawQuery) ? json_decode($rawQuery, true) : null;
        if (!is_array($query)) {
            $this->messenger()->addError('Invalid batch query.'); // @translate
            return $this->redirect()->toRoute('admin/table', ['action' => 'browse'], true);
        }
        unset($query['submit'], $query['page'], $query['per_page'], $query['limit'],
            $query['offset'], $query['sort_by'], $query['sort_order']);

        $form = $this->getForm(ConfirmForm::class);
        $form->setData($this->getRequest()->getPost());
        if ($form->isValid()) {
            $job = $this->jobDispatcher()->dispatch(\Omeka\Job\BatchDelete::class, [
                'resource' => 'tables',
                'query' => $query,
            ]);
            $urlPlugin = $this->url();
            $message = new PsrMessage(
                'Deleting tables started in background (job {link_job}#{job_id}{link_end}, {link_log}logs{link_end}).', // @translate
                [
                    'link_job' => sprintf('<a href="%s">', htmlspecialchars($urlPlugin->fromRoute('admin/id', ['controller' => 'job', 'id' => $job->getId()]))),
                    'job_id' => $job->getId(),
                    'link_end' => '</a>',
                    'link_log' => class_exists('Log\Module', false)
                        ? sprintf('<a href="%1$s">', htmlspecialchars($urlPlugin->fromRoute('admin/default', ['controller' => 'log'], ['query' => ['job_id' => $job->getId()]])))
                        : sprintf('<a href="%1$s" target="_blank" rel="noopener noreferrer">', htmlspecialchars($urlPlugin->fromRoute('admin/id', ['controller' => 'job', 'action' => 'log', 'id' => $job->getId()]))),
                ]
            );
            $message->setEscapeHtml(false);
            $this->messenger()->addSuccess($message);
        } else {
            $this->messenger()->addFormErrors($form);
        }
        return $this->redirect()->toRoute('admin/table', ['action' => 'browse'], ['query' => $this->params()->fromQuery()], true);
    }

    /**
     * Get the codes of a tree table for the text area of the form.
     *
     * The codes are ordered like the tree, so a parent is always displayed
     * before its children, and only the keys of the form are kept: the position
     * is rebuilt from the order of the lines.
     */
    protected function codesForTreeForm(TableRepresentation $table): array
    {
        // A code may have multiple labels, so the entities are grouped by code.
        $entitiesByCode = [];
        foreach ($table->codesEntities() as $codeEntity) {
            $entitiesByCode[$codeEntity->getCode()][] = $codeEntity;
        }

        $result = [];
        foreach ($table->flatTree() as $data) {
            foreach ($entitiesByCode[$data['code']] ?? [] as $codeEntity) {
                $result[] = [
                    'code' => $codeEntity->getCode(),
                    'label' => $codeEntity->getLabel(),
                    'parent' => $table->parentCode($data['code']),
                ];
            }
        }
        return $result;
    }

    /**
     * Get the codes of a tree table as a flat list of nodes for jstree.
     *
     * @see \Thesaurus\Controller\Admin\ThesaurusController::jstreeAction()
     */
    public function jstreeAction()
    {
        if (!$this->getRequest()->isXmlHttpRequest()) {
            throw new NotFoundException();
        }

        $table = $this->getTableFromRoute();
        if (!$table->isTree()) {
            throw new NotFoundException();
        }

        return new JsonModel($this->jsFlatTree($table));
    }

    /**
     * Display and update the tree of the codes of a table.
     */
    public function structureAction()
    {
        $table = $this->getTableFromRoute();

        if (!$table->isTree()) {
            $this->messenger()->addError(new PsrMessage(
                'The table "{table}" is not a tree: enable the option to manage the codes as a tree first.', // @translate
                ['table' => $table->slug()]
            ));
            return $this->redirect()->toUrl($table->adminUrl());
        }

        $form = null;
        if ($table->userIsAllowed('update')) {
            $form = $this->getForm(\Laminas\Form\Form::class)
                ->setAttribute('id', 'table-tree-form');
            if ($this->getRequest()->isPost()) {
                $formData = $this->params()->fromPost();
                $jstree = empty($formData['jstree']) ? null : json_decode($formData['jstree'], true);
                $form->setData($formData);
                if (!$form->isValid()) {
                    $this->messenger()->addFormErrors($form);
                } elseif (!is_array($jstree)) {
                    $this->messenger()->addError('The structure sent by the browser is not valid.'); // @translate
                } else {
                    $this->updateTableStructure($table, $jstree);
                    return $this->redirect()->toUrl($table->adminUrl('structure'));
                }
            }
        }

        return new ViewModel([
            'table' => $table,
            'resource' => $table,
            'form' => $form,
        ]);
    }

    /**
     * Build the list of nodes of the tree, ordered by level and position.
     */
    protected function jsFlatTree(TableRepresentation $table): array
    {
        $ids = [];
        foreach ($table->codesEntities() as $codeEntity) {
            $ids[$codeEntity->getCode()] ??= $codeEntity->getId();
        }

        $result = [];
        foreach ($table->flatTree() as $data) {
            $parent = $table->parentCode($data['code']);
            $result[] = [
                'id' => (string) $ids[$data['code']],
                'parent' => $parent === null ? '#' : (string) $ids[$parent],
                'text' => $data['label'],
                // The plugin "removenode" of the core reads and writes the key
                // "data" of each node, so it must exist and be an object: an
                // empty array is serialized as a json array by the browser and
                // the flag "remove" set by the plugin would be lost.
                'data' => (object) [],
            ];
        }
        return $result;
    }

    /**
     * Convert the flat data of jstree into the list of codes of the table.
     *
     * The nodes are ordered by the tree, so a parent is always before its
     * children. Only the codes of the table are kept, so a node coming from
     * another table or already removed is skipped.
     *
     * @return array List of codes with keys "code", "label" and "parent".
     */
    protected function jstreeToCodes(TableRepresentation $table, array $structure): array
    {
        $codesById = [];
        foreach ($table->codesEntities() as $id => $codeEntity) {
            $codesById[$id] = $codeEntity;
        }

        // A removed node removes its descendants, like the display does.
        $removed = [];
        foreach ($structure as $element) {
            $id = empty($element['id']) ? null : (int) $element['id'];
            if ($id && !empty($element['data']['remove'])) {
                $removed[$id] = true;
            }
        }

        $codes = [];
        foreach ($structure as $element) {
            $id = empty($element['id']) ? null : (int) $element['id'];
            $codeEntity = $codesById[$id] ?? null;
            if (!$codeEntity || isset($removed[$id])) {
                continue;
            }
            $parentId = empty($element['parent']) || $element['parent'] === '#'
                ? null
                : (int) $element['parent'];
            if ($parentId && isset($removed[$parentId])) {
                $removed[$id] = true;
                continue;
            }
            $parent = $parentId && $parentId !== $id ? ($codesById[$parentId] ?? null) : null;
            $codes[] = [
                'code' => $codeEntity->getCode(),
                'label' => $codeEntity->getLabel(),
                'parent' => $parent ? $parent->getCode() : null,
            ];
        }

        return $codes;
    }

    /**
     * Update the hierarchy of the codes of a table from the jstree data.
     */
    protected function updateTableStructure(TableRepresentation $table, array $structure): self
    {
        $codes = $this->jstreeToCodes($table, $structure);
        $countRemoved = $table->codeCount() - count($codes);

        $this->api()->update('tables', $table->id(), ['o:codes' => $codes], [], ['isPartial' => true]);

        $this->messenger()->addSuccess('Structure successfully updated.'); // @translate
        if ($countRemoved > 0) {
            $this->messenger()->addWarning(new PsrMessage(
                '{count} codes were removed, with their descendants.', // @translate
                ['count' => $countRemoved]
            ));
        }

        return $this;
    }

    /**
     * @throws \Omeka\Api\Exception\NotFoundException
     */
    protected function getTableFromRoute(): TableRepresentation
    {
        $slug = $this->params('slug');
        $response = $this->api()->read('tables', is_numeric($slug) ? ['id' => $slug] : ['slug' => $slug]);
        return $response->getContent();
    }
}
