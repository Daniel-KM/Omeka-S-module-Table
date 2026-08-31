<?php declare(strict_types=1);

namespace Table\Api\Adapter;

use Common\Api\Adapter\CommonAdapterTrait;
use Common\Stdlib\PsrMessage;
use Doctrine\ORM\QueryBuilder;
use Omeka\Api\Adapter\AbstractEntityAdapter;
use Omeka\Api\Adapter\SiteSlugTrait;
use Omeka\Api\Request;
use Omeka\Entity\EntityInterface;
use Omeka\Stdlib\ErrorStore;
use Table\Entity\Code;
use Table\Entity\Table;

class TableAdapter extends AbstractEntityAdapter
{
    use CommonAdapterTrait;
    use SiteSlugTrait;

    protected $sortFields = [
        'id' => 'id',
        'owner' => 'owner',
        'slug' => 'slug',
        'is_associative' => 'isAssociative',
        'is_tree' => 'isTree',
        'is_public' => 'isPublic',
        'title' => 'title',
        'lang' => 'lang',
        'source' => 'source',
        'comment' => 'comment',
        'created' => 'created',
        'modified' => 'modified',
    ];

    protected $scalarFields = [
        'id' => 'id',
        'owner' => 'owner',
        'slug' => 'slug',
        'is_associative' => 'isAssociative',
        'is_tree' => 'isTree',
        'is_public' => 'isPublic',
        'title' => 'title',
        'lang' => 'lang',
        'source' => 'source',
        'comment' => 'comment',
        'created' => 'created',
        'modified' => 'modified',
    ];

    protected $queryFields = [
        'id' => [
            'owner_id' => 'owner',
        ],
        'string' => [
            'slug' => 'slug',
            'title' => 'title',
        ],
        // TODO string_empty or string ???
        'string_empty' => [
            'lang' => 'lang',
            'source' => 'source',
            'comment' => 'comment',
        ],
        'bool' => [
            'is_associative' => 'isAssociative',
            'is_tree' => 'isTree',
            'is_public' => 'isPublic',
        ],
        'datetime_operator' => [
            'created' => 'created',
            'modified' => 'modified',
        ],
    ];

    public function getResourceName()
    {
        return 'tables';
    }

    public function getRepresentationClass()
    {
        return \Table\Api\Representation\TableRepresentation::class;
    }

    public function getEntityClass()
    {
        return \Table\Entity\Table::class;
    }

    public function buildQuery(QueryBuilder $qb, array $query): void
    {
        $this->buildQueryFields($qb, $query);
        $this->filterVisibility($qb);
    }

    protected function filterVisibility(QueryBuilder $qb): void
    {
        $services = $this->getServiceLocator();
        $acl = $services->get('Omeka\Acl');
        if ($acl->userIsAllowed(\Table\Entity\Table::class, 'view-all')) {
            return;
        }
        $identity = $services->get('Omeka\AuthenticationService')->getIdentity();
        $expr = $qb->expr();
        if ($identity) {
            $qb->andWhere($expr->orX(
                $expr->eq('omeka_root.isPublic', '1'),
                $expr->eq('omeka_root.owner', $qb->createNamedParameter($identity))
            ));
        } else {
            $qb->andWhere($expr->eq('omeka_root.isPublic', '1'));
        }
    }

    public function sortQuery(QueryBuilder $qb, array $query): void
    {
        if (isset($query['sort_by']) && $query['sort_by'] === 'code_count') {
            $expr = $qb->expr();
            $alias = $this->getEntityClass();
            $codeAlias = $this->createAlias();
            $qb
                ->leftJoin(\Table\Entity\Code::class, $codeAlias, 'WITH', $expr->eq("$codeAlias.table", "omeka_root.id"))
                ->addSelect("COUNT($codeAlias.id) AS HIDDEN code_count")
                ->groupBy('omeka_root.id')
                ->addOrderBy('code_count', $query['sort_order'] ?? 'asc');
            return;
        }
        parent::sortQuery($qb, $query);
    }

    public function hydrate(
        Request $request,
        EntityInterface $entity,
        ErrorStore $errorStore
    ): void {
        /** @var \Table\Entity\Table $entity */

        $data = $request->getContent();

        $this->hydrateOwner($request, $entity);

        // Set title first, because it may be used for the slug.
        if ($this->shouldHydrate($request, 'o:title')) {
            $title = trim($data['o:title'] ?? '') ?: null;
            $entity->setTitle($title);
        }

        if ($this->shouldHydrate($request, 'o:slug')) {
            $title = $entity->getTitle() ?? $data['o:title'] ?? null;
            $slug = mb_strtolower(trim($data['o:slug'] ?? ''));
            if ($slug === ''
                && $request->getOperation() === Request::CREATE
                && is_string($title)
                && $title !== ''
            ) {
                $slug = $this->getAutomaticSlug($title);
                if (is_numeric($slug)) {
                    $slug = 't-' . $slug;
                }
                $slug = mb_substr($slug, 0, 190);
            }
            $entity->setSlug($slug);
        }

        if ($this->shouldHydrate($request, 'o:is_associative')) {
            $entity->setIsAssociative(!empty($data['o:is_associative']));
        }

        if ($this->shouldHydrate($request, 'o:is_tree')) {
            $entity->setIsTree(!empty($data['o:is_tree']));
        }

        if ($this->shouldHydrate($request, 'o:is_public')) {
            $entity->setIsPublic((bool) $request->getValue('o:is_public', true));
        }

        if ($this->shouldHydrate($request, 'o:lang')) {
            $lang = trim($data['o:lang'] ?? '') ?: null;
            $entity->setLang($lang);
        }

        if ($this->shouldHydrate($request, 'o:source')) {
            $source = trim($data['o:source'] ?? '') ?: null;
            $entity->setSource($source);
        }

        if ($this->shouldHydrate($request, 'o:comment')) {
            $comment = trim($data['o:comment'] ?? '') ?: null;
            $entity->setComment($comment);
        }

        if ($this->shouldHydrate($request, 'o:codes')) {
            $this->hydrateCodes($request, $entity, $errorStore);
        }

        $this->updateTimestamps($request, $entity);
    }

    protected function hydrateCodes(
        Request $request,
        Table $table,
        ErrorStore $errorStore
    ): void {
        $codes = $request->getValue('o:codes') ?: [];

        $isTree = $table->isTree();

        // Codes are already checked in validateRequest().
        $codes = $this->cleanListOfCodesAndLabels($codes, $isTree);

        // Only associative should deduplicate codes by code.
        $isAssociative = $table->isAssociative();
        if ($isAssociative) {
            $codes = $this->deduplicateByTransliteratedCodes($codes);
        }

        $tableCodes = $table->getCodes();
        $existingCodes = $tableCodes->toArray();
        $newCodes = [];

        // The parent is designated by its code, so all entities are prepared
        // first, then the hierarchy is set in a second pass.
        $entitiesByCode = [];

        foreach ($codes as $codeData) {
            $codeEntity = current($existingCodes);
            if ($codeEntity === false) {
                $codeEntity = new Code();
                $codeEntity->setTable($table);
                $newCodes[] = $codeEntity;
            } else {
                // Null out values as we re-use them.
                $existingCodes[key($existingCodes)] = null;
                next($existingCodes);
            }
            $codeEntity
                ->setCode((string) $codeData['code'])
                ->setLabel((string) $codeData['label'])
                ->setParent(null)
                ->setPosition($isTree ? $codeData['position'] : null);
            // In case of a duplicated code, the first one is the parent.
            $entitiesByCode[(string) $codeData['code']] ??= $codeEntity;
        }

        if ($isTree) {
            foreach ($codes as $codeData) {
                $parentCode = $codeData['parent'];
                if ($parentCode === null || $parentCode === $codeData['code']) {
                    continue;
                }
                $parentEntity = $entitiesByCode[$parentCode] ?? null;
                $codeEntity = $entitiesByCode[(string) $codeData['code']] ?? null;
                if ($parentEntity && $codeEntity && $parentEntity !== $codeEntity) {
                    $codeEntity->setParent($parentEntity);
                }
            }
            $this->fillPositions($entitiesByCode);
        }

        // Remove any codes that weren't reused.
        foreach ($existingCodes as $key => $existingCode) {
            if ($existingCode !== null) {
                $tableCodes->remove($key);
            }
        }

        // Add any new codes that had to be created.
        foreach ($newCodes as $newCode) {
            $tableCodes->add($newCode);
        }
    }

    /**
     * Set a continuous position to the codes of each level of the tree.
     *
     * The positions sent by the client may be missing or duplicated, so they
     * are only used to order the codes inside their level.
     *
     * @param \Table\Entity\Code[] $entitiesByCode
     */
    protected function fillPositions(array $entitiesByCode): void
    {
        $levels = [];
        $index = 0;
        foreach ($entitiesByCode as $codeEntity) {
            $parent = $codeEntity->getParent();
            $parentCode = $parent ? $parent->getCode() : '';
            // The index keeps the original order for the codes without
            // position, and breaks the ties between equal positions.
            $levels[$parentCode][] = [$codeEntity->getPosition(), ++$index, $codeEntity];
        }

        foreach ($levels as $level) {
            usort($level, fn ($a, $b) => ($a[0] ?? PHP_INT_MAX) <=> ($b[0] ?? PHP_INT_MAX) ?: $a[1] <=> $b[1]);
            $position = 0;
            foreach ($level as $data) {
                $data[2]->setPosition(++$position);
            }
        }
    }

    /**
     * Check that the parents of a tree exist and that there is no cycle.
     *
     * @param array $codes Codes prepared via cleanListOfCodesAndLabels().
     */
    protected function validateTree(array $codes, ErrorStore $errorStore): bool
    {
        // The parent may be null, so the key is checked and not the value: the
        // first occurrence of a duplicated code carries the parent.
        $parents = [];
        foreach ($codes as $codeData) {
            if (!array_key_exists($codeData['code'], $parents)) {
                $parents[$codeData['code']] = $codeData['parent'];
            }
        }

        $unknown = [];
        foreach ($parents as $parent) {
            if ($parent !== null && !array_key_exists($parent, $parents)) {
                $unknown[$parent] = $parent;
            }
        }
        if ($unknown) {
            $errorStore->addError('o:codes', new PsrMessage(
                'Some parent codes do not exist in the table: {list}.', // @translate
                ['list' => implode(', ', $unknown)]
            ));
            return false;
        }

        foreach ($parents as $code => $parent) {
            $seen = [$code => true];
            while ($parent !== null) {
                if (isset($seen[$parent])) {
                    $errorStore->addError('o:codes', new PsrMessage(
                        'The code "{code}" is one of its own parents.', // @translate
                        ['code' => $code]
                    ));
                    return false;
                }
                $seen[$parent] = true;
                $parent = $parents[$parent] ?? null;
            }
        }

        return true;
    }

    public function validateRequest(Request $request, ErrorStore $errorStore): void
    {
        $data = $request->getContent();

        // A table should have a title.
        if (isset($data['o:title'])
            && (!is_string($data['o:title']) || $data['o:title'] === '')
        ) {
            $errorStore->addError('o:title', new PsrMessage(
                'A table must have a title.' // @translate
            ));
        }

        // A table should have valid codes.
        if (!empty($data['o:codes'])) {
            if (!is_array($data['o:codes'])) {
                $errorStore->addError('o:codes', new PsrMessage(
                    'The codes must be an array.' // @translate
                ));
            } else {
                $isAssociative = !empty($data['o:is_associative']);
                $isTree = !empty($data['o:is_tree']);
                $this->validateCodes($data['o:codes'], [
                    'o:is_associative' => $isAssociative,
                    'o:is_tree' => $isTree,
                    'error_store' => $errorStore,
                ]);
            }
        }
    }

    /**
     * Check if a list of codes (code/label) is valid.
     *
     * If the codes are associative (one label by code), the transliterated
     * codes should be unique.
     *
     * When multiple labels are allowed, codes can be duplicated, except when
     * they are variants (diacritic and case).
     *
     *  @param array $context Managed keys:
     *  - o:is_associative (bool)
     *  - o:is_tree (bool)
     *  - error_store (ErrorStore)
     */
    public function validateCodes(?array $codes, array $context = []): bool
    {
        if (!$codes) {
            return true;
        }

        $isAssociative = !empty($context['o:is_associative']);
        $isTree = !empty($context['o:is_tree']);
        $errorStore = $context['error_store'] ?? new ErrorStore();

        // Pre-normalize codes to simplify checks.
        $codes = $this->cleanListOfCodesAndLabels($codes, $isTree);

        if ($isTree && !$this->validateTree($codes, $errorStore)) {
            return false;
        }

        if ($isAssociative) {
            $clean = $this->deduplicateByTransliteratedCodes($codes);
            if (count($clean) !== count($codes)) {
                $errors = array_map('unserialize', array_diff(array_map('serialize', $codes), array_map('serialize', $clean)));
                $errorStore->addError('o:codes', new PsrMessage(
                    'Some codes are not unique once transliterated: {list}.', // @translate
                    ['list' => implode(', ', array_column($errors, 'code'))]
                ));
                return false;
            }
            return true;
        }

        // Prepare checks one time.
        $checks = [];
        $checks2 = [];
        foreach ($codes as $codeData) {
            $code = $this->stringToLowercaseAscii($codeData['code']);
            $checks[$codeData['code']] = true;
            $checks2[$code] = true;
        }

        // Checks transliterated codes.
        if (count($checks) !== count($checks2)) {
            $errors = array_diff_key(array_keys($checks), array_keys($checks2));
            $errorStore->addError('o:codes', new PsrMessage(
                'Some codes are not unique once transliterated: {list}.', // @translate
                ['list' => implode(', ', $errors)]
            ));
            return false;
        }

        return true;
    }

    public function validateEntity(EntityInterface $entity, ErrorStore $errorStore): void
    {
        $title = $entity->getTitle();
        if (!is_string($title) || $title === '') {
            $errorStore->addError('o:title', 'A table must have a title.'); // @translate
        }

        $slug = $entity->getSlug();
        if (!is_string($slug) || $slug === '') {
            $errorStore->addError('o:slug', 'The slug cannot be empty.'); // @translate
        } else {
            if (mb_strlen($slug) >= 190) {
                $errorStore->addError('o:slug', 'A slug cannot be longer than 190 characters.'); // @translate
            }
            if (preg_match('/[^a-zA-Z0-9_-]/u', $slug)) {
                $errorStore->addError('o:slug', 'A slug can only contain letters, numbers, underscores, and hyphens.'); // @translate
            } elseif (preg_match('/[^a-z0-9_-]/u', $slug)) {
                $errorStore->addError('o:slug', 'A slug should be lower case.'); // @translate
            } elseif (is_numeric($slug)) {
                $errorStore->addError('o:slug', 'A slug should not be a numeric string.'); // @translate
            } elseif (in_array($slug, ['index', 'search', 'view', 'browse', 'add', 'edit', 'show', 'show-details', 'delete', 'delete-confirm', 'batch-edit', 'batch-edit-all'])) {
                $errorStore->addError('o:slug', 'A slug cannot be a reserved keyword.'); // @translate
            }
            if (!$this->isUnique($entity, ['slug' => $slug])) {
                $errorStore->addError('o:slug', new PsrMessage(
                    'The slug "{slug}" is already taken.', // @translate
                    ['slug' => $slug]
                ));
            }
        }
    }

    /**
     * Check if values are well-formed with code/label and deduplicate.
     *
     * Normally, this is checked in form, but it may be skipped via api.
     */
    public function cleanListOfCodesAndLabels(array $codes, bool $isTree = false): array
    {
        $result = [];

        foreach ($codes as $codeData) {
            $parent = isset($codeData['parent']) ? trim((string) $codeData['parent']) : '';
            $position = isset($codeData['position']) && $codeData['position'] !== ''
                ? (int) $codeData['position']
                : null;
            $codeData = array_filter(array_map(fn ($v) => strlen($v ?? '') ? trim((string) $v) : '', $codeData), 'strlen');
            ksort($codeData);
            if (isset($codeData['code']) || isset($codeData['label'])) {
                $result[] = [
                    'code' => $codeData['code'] ?? $codeData['label'],
                    'label' => $codeData['label'] ?? $codeData['code'],
                    'parent' => $parent === '' ? null : $parent,
                    'position' => $position,
                ];
            }
        }

        // In all cases, remove full duplicates (code and label).
        $result = array_values(array_map('unserialize', array_unique(array_map('serialize', $result))));

        // A tree keeps the order of the input, that is the order of the levels:
        // a code cannot be sorted before its parent, and the position orders
        // the codes inside each level.
        if ($isTree) {
            return $result;
        }

        // Order codes by code and labels early.
        $cmp = function ($a, $b) {
            return strcasecmp((string) $a['code'], (string) $b['code'])
                ?: strcasecmp((string) $a['label'], (string) $b['label']);
        };
        usort($result, $cmp);

        return $result;
    }

    /**
     * Deduplicate transliterated codes from an array of arrays with key "code".
     *
     * @param array $codes Codes should be already prepared via cleanListOfCodesAndLabelsAndLangs().
     */
    public function deduplicateByTransliteratedCodes(array $codes): array
    {
        $result = [];
        foreach ($codes as $codeData) {
            $cleanCode = $this->stringToLowercaseAscii($codeData['code']);
            $result[$cleanCode] = $codeData;
        }
        return array_values($result);
    }

    /**
     * Remove diacritics from a string and set it lowercase.
     *
     * Mysql is case insensitive and skips diacritics so php should do the same.
     *
     * Don't use iconv() neither mb_convert_encoding(), that are system
     * dependant and that provides bad conversion by default.
     */
    public function stringToLowercaseAscii($string): string
    {
        static $isLogged;

        // Don't use iconv, that transliterates badly to ascii, depending on
        // system config. The same for mb_convert_encoding(),
        $string = (string) $string;
        if (extension_loaded('intl')) {
            static $transliterator;
            $transliterator ??= \Transliterator::createFromRules(':: NFD; :: [:Nonspacing Mark:] Remove; :: NFC;');
            $string = $transliterator->transliterate($string);
        } elseif (!$isLogged) {
            $this->getServiceLocator()->get('Omeka\Logger')->warn(
                'The php extension "intl" is not installed, so transliteration to ascii is not managed.' // @translate
            );
            $isLogged = true;
        }
        return mb_strtolower($string, 'UTF-8');
    }
}
