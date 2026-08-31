<?php declare(strict_types=1);

namespace Table\Api\Representation;

use DateTime;
use Omeka\Api\Representation\AbstractEntityRepresentation;
use Omeka\Api\Representation\UserRepresentation;

class TableRepresentation extends AbstractEntityRepresentation
{
    /**
     * @var \Table\Entity\Table
     */
    protected $resource;

    /**
     * Associative array of codes and labels.
     *
     * @var array
     */
    protected $codes;

    /**
     * Associative array of codes in lower case without diacritics and codes.
     *
     * @var array
     */
    protected $cleanCodesToCodes;

    /**
     * Associative array of labels in lower case without diacritics and codes.
     *
     * @var array
     */
    protected $cleanLabelsToCodes;

    /**
     * Associative array of labels and codes.
     *
     * @var array
     */
    protected $labelsToCodes;

    /**
     * Associative array of codes and parent codes, for a tree table.
     *
     * @var array
     */
    protected $parentCodes;

    /**
     * Associative array of parent codes and list of children codes.
     *
     * @var array
     */
    protected $childrenCodes;

    public function getControllerName()
    {
        return 'table';
    }

    public function getJsonLdType()
    {
        return 'o:Table';
    }

    public function getJsonLd()
    {
        $owner = $this->owner();
        $modified = $this->modified();

        return [
            'o:id' => $this->id(),
            'o:owner' => $owner ? $owner->getReference()->jsonSerialize() : null,
            'o:slug' => $this->slug(),
            'o:is_associative' => $this->isAssociative(),
            'o:is_tree' => $this->isTree(),
            'o:is_public' => $this->isPublic(),
            'o:title' => $this->title(),
            'o:lang' => $this->lang(),
            'o:source' => $this->source(),
            'o:comment' => $this->comment(),
            'o:created' => [
                '@value' => $this->getDateTime($this->created())->jsonSerialize(),
                '@type' => 'http://www.w3.org/2001/XMLSchema#dateTime',
            ],
            'o:modified' => $modified
                ? [
                    '@value' => $this->getDateTime($modified)->jsonSerialize(),
                    '@type' => 'http://www.w3.org/2001/XMLSchema#dateTime',
                ] : null,
            'o:codes' => $this->codes(),
        ];
    }

    public function owner(): ?UserRepresentation
    {
        $owner = $this->resource->getOwner();
        return $owner
            ? $this->getAdapter('users')->getRepresentation($owner)
            : null;
    }

    public function slug(): string
    {
        return $this->resource->getSlug();
    }

    public function isAssociative(): bool
    {
        return $this->resource->isAssociative();
    }

    public function isTree(): bool
    {
        return $this->resource->isTree();
    }

    public function isPublic(): bool
    {
        return $this->resource->isPublic();
    }

    public function title(): string
    {
        return $this->resource->getTitle();
    }

    /**
     * For simplicity with generic code.
     */
    public function displayTitle(): string
    {
        return $this->title();
    }

    public function lang(): ?string
    {
        return $this->resource->getLang();
    }

    /**
     * Base slug, without the trailing "-<lang>" suffix when it matches the
     * declared language. Used to group sibling translation tables.
     */
    public function baseSlug(): string
    {
        $slug = $this->slug();
        $lang = $this->lang();
        if ($lang !== null && $lang !== '' && str_ends_with($slug, '-' . $lang)) {
            return substr($slug, 0, -strlen($lang) - 1);
        }
        return $slug;
    }

    /**
     * Find a sibling table for the given locale, by slug convention
     * "<baseSlug>-<locale>". Falls back to this table when none matches.
     */
    public function siblingForLang(?string $lang): self
    {
        if ($lang === null || $lang === '' || $lang === $this->lang()) {
            return $this;
        }
        $candidate = $this->baseSlug() . '-' . $lang;
        $api = $this->getServiceLocator()->get('Omeka\ApiManager');
        $tables = $api->search('tables', ['slug' => $candidate, 'limit' => 1])->getContent();
        return $tables ? reset($tables) : $this;
    }

    public function source(): ?string
    {
        return $this->resource->getSource();
    }

    public function comment(): ?string
    {
        return $this->resource->getComment();
    }

    public function created(): DateTime
    {
        return $this->resource->getCreated();
    }

    public function modified(): ?DateTime
    {
        return $this->resource->getModified();
    }

    /**
     * Get all codes of the table, according to value of "is_associative".
     *
     * When the table is associative, the codes are a flat array of codes/labels
     * pairs. When the table is not associative, the codes are a list of codes
     * associated to an array of labels.
     */
    public function codes(): array
    {
        if (is_array($this->codes)) {
            return $this->codes;
        }

        $this->codes = [];
        $this->cleanCodesToCodes = [];
        $this->cleanLabelsToCodes = [];
        $this->labelsToCodes = [];

        // Prepare all internal lists of codes and cleaned codes one time. Order
        // is done via doctrine.

        // In case of duplicates, the last code is kept, like in database.
        // TODO Find a way to convert only the last one (but useless, because it should be the first one in most of the cases).

        /** @var \Table\Entity\Code $code */
        if ($this->isAssociative()) {
            foreach ($this->resource->getCodes() as $code) {
                $codeCode = $code->getCode();
                $codeLabel = $code->getLabel();
                $cleanCode = $this->adapter->stringToLowercaseAscii($codeCode);
                $cleanLabel = $this->adapter->stringToLowercaseAscii($codeLabel);
                $this->codes[$codeCode] = $codeLabel;
                $this->cleanCodesToCodes[$cleanCode] = $codeCode;
                $this->cleanLabelsToCodes[$cleanLabel] = $codeCode;
                $this->labelsToCodes[$codeLabel] = $codeCode;
            }
        } else {
            foreach ($this->resource->getCodes() as $code) {
                $codeCode = $code->getCode();
                $codeLabel = $code->getLabel();
                $cleanCode = $this->adapter->stringToLowercaseAscii($codeCode);
                $cleanLabel = $this->adapter->stringToLowercaseAscii($codeLabel);
                $this->codes[$codeCode][] = $codeLabel;
                $this->cleanCodesToCodes[$cleanCode] = $codeCode;
                $this->cleanLabelsToCodes[$cleanLabel] = $codeCode;
                $this->labelsToCodes[$codeLabel] = $codeCode;
            }
        }
        return $this->codes;
    }

    /**
     * Get the codes of the tables as a list of pairs code/label.
     *
     * When the original table is not associative, the label is the last one.
     */
    public function codesAssociative(): array
    {
        if ($this->isAssociative()) {
            return $this->codes();
        }

        if ($this->codes === null) {
            $this->codes();
        }

        $result = [];
        foreach ($this->codes as $code => $labels) {
            $result[$code] = is_array($labels) ? end($labels) : $labels;
        }
        return $result;
    }

    /**
     * Get the codes of the tables as a list of code with associated labels.
     */
    public function codesMultiple(): array
    {
        if (!$this->isAssociative()) {
            return $this->codes();
        }

        if ($this->codes === null) {
            $this->codes();
        }

        $result = [];
        foreach ($this->codes as $code => $label) {
            $result[$code] = [$label];
        }

        return $result;
    }

    /**
     * Get the codes of the tables as a list of code with data as array.
     */
    public function codesData(): array
    {
        $isTree = $this->isTree();
        $result = [];
        foreach ($this->resource->getCodes() as $codeEntity) {
            // The code may be used multiple times, so it is not used as key.
            $data = [
                'code' => $codeEntity->getCode(),
                'label' => $codeEntity->getLabel(),
            ];
            if ($isTree) {
                $parent = $codeEntity->getParent();
                $data['parent'] = $parent ? $parent->getCode() : null;
                $data['position'] = $codeEntity->getPosition();
            }
            $result[] = $data;
        }
        return $result;
    }

    /**
     * Prepare the hierarchy of the codes of a tree table.
     *
     * A code may be used by multiple labels, so the hierarchy is stored by code
     * and the first entity of a code carries the parent.
     */
    protected function prepareTree(): void
    {
        if ($this->parentCodes !== null) {
            return;
        }

        $this->parentCodes = [];
        $this->childrenCodes = [];

        if (!$this->isTree()) {
            return;
        }

        foreach ($this->resource->getCodes() as $codeEntity) {
            $code = $codeEntity->getCode();
            if (isset($this->parentCodes[$code])) {
                continue;
            }
            $parent = $codeEntity->getParent();
            $this->parentCodes[$code] = $parent ? $parent->getCode() : null;
        }

        foreach ($this->parentCodes as $code => $parentCode) {
            $this->childrenCodes[(string) $parentCode][] = $code;
        }
    }

    /**
     * Get the parent code of a code, or null for a top level code.
     */
    public function parentCode($code): ?string
    {
        $this->prepareTree();
        return $this->parentCodes[(string) $code] ?? null;
    }

    /**
     * Get the children codes of a code, or the top level codes when null.
     */
    public function childrenCodes($code = null): array
    {
        $this->prepareTree();
        return $this->childrenCodes[(string) $code] ?? [];
    }

    /**
     * Get the ascendant codes of a code, from the top level to the parent.
     *
     * The loop is limited, so a hierarchy broken in database cannot hang the
     * rendering.
     */
    public function ascendantCodes($code): array
    {
        $this->prepareTree();
        $code = (string) $code;
        $result = [];
        $seen = [$code => true];
        $parent = $this->parentCodes[$code] ?? null;
        while ($parent !== null && !isset($seen[$parent])) {
            $seen[$parent] = true;
            $result[] = $parent;
            $parent = $this->parentCodes[$parent] ?? null;
        }
        return array_reverse($result);
    }

    public function ascendantCodesOrSelf($code): array
    {
        $result = $this->ascendantCodes($code);
        $result[] = (string) $code;
        return $result;
    }

    /**
     * Get the labels of a code and of its ascendants as a single string.
     */
    public function ascendanceFromCode($code, string $separator = ' > '): string
    {
        $labels = [];
        foreach ($this->ascendantCodesOrSelf($code) as $ascendantCode) {
            $labels[] = $this->labelFromCode($ascendantCode) ?? $ascendantCode;
        }
        return implode($separator, $labels);
    }

    /**
     * Get the codes as a nested tree of arrays with keys "code", "label" and
     * "children".
     */
    public function tree(): array
    {
        $this->prepareTree();
        return $this->treeBranch(null, 0);
    }

    /**
     * Get the codes as a flat list of arrays with keys "code", "label" and
     * "level", ordered like the tree.
     */
    public function flatTree(): array
    {
        $result = [];
        $flatten = function (array $branch) use (&$flatten, &$result): void {
            foreach ($branch as $data) {
                $children = $data['children'];
                unset($data['children']);
                $result[] = $data;
                $flatten($children);
            }
        };
        $flatten($this->tree());
        return $result;
    }

    /**
     * Build recursively the children of a code. The level is limited in order
     * to avoid an infinite loop when the hierarchy is broken in database.
     */
    protected function treeBranch(?string $code, int $level): array
    {
        if ($level > 100) {
            return [];
        }
        $result = [];
        foreach ($this->childrenCodes($code) as $childCode) {
            $result[] = [
                'code' => $childCode,
                'label' => $this->labelFromCode($childCode) ?? $childCode,
                'level' => $level,
                'children' => $this->treeBranch($childCode, $level + 1),
            ];
        }
        return $result;
    }

    /**
     * Get the entities of the codes, ordered by position and code.
     *
     * Only the tree editor needs them, because a node is identified by the id
     * of the code and not by the code itself, that may be duplicated.
     *
     * @return \Table\Entity\Code[]
     */
    public function codesEntities(): array
    {
        $result = [];
        foreach ($this->resource->getCodes() as $codeEntity) {
            $result[$codeEntity->getId()] = $codeEntity;
        }
        return $result;
    }

    /**
     * Get the total codes of the table.
     */
    public function codeCount(): int
    {
        return $this->resource->getCodes()->count();
    }

    /**
     * Get a label from a code.
     *
     * @param string|int $code Int is managed in order to fix array issues.
     * @param bool $strict Don't check transliterated lower case code.
     * @return string|null In case of a transliterated lower case duplicate, the
     *   last one is returned, like database.
     */
    public function labelFromCode($code, bool $strict = false): ?string
    {
        if ($this->codes === null) {
            $this->codes();
        }

        $code = (string) $code;
        if (isset($this->codes[$code])) {
            return $this->isAssociative()
                ? $this->codes[$code]
                : end($this->codes[$code]);
        }

        if ($strict) {
            return null;
        }

        $cleanCode = $this->adapter->stringToLowercaseAscii($code);
        if (!isset($this->cleanCodesToCodes[$cleanCode])) {
            return null;
        }

        $realCode = $this->cleanCodesToCodes[$cleanCode];
        return $this->isAssociative()
            ? $this->codes[$realCode]
            : end($this->codes[$realCode]);
    }

    /**
     * Get all labels for a code.
     *
     * @param string|int $code Int is managed in order to fix array issues.
     * @param bool $strict Don't check transliterated lower case code.
     * @return string|null In case of a transliterated lower case duplicate, the
     *   last one is returned, like database.
     */
    public function labelsFromCode($code, bool $strict = false): array
    {
        if ($this->isAssociative()) {
            return (array) $this->labelFromCode($code, $strict);
        }

        if ($this->codes === null) {
            $this->codes();
        }

        $code = (string) $code;
        if (isset($this->codes[$code])) {
            return $this->codes[$code];
        }

        if ($strict) {
            return [];
        }

        $cleanCode = $this->adapter->stringToLowercaseAscii($code);
        return isset($this->cleanCodesToCodes[$cleanCode])
            ? $this->codes[$this->cleanCodesToCodes[$cleanCode]]
            : [];
    }

    /**
     * Get a code from a label.
     *
     * @param string|int $label Int is managed in order to fix array issues.
     * @param bool $strict Don't check transliterated lower case label.
     * @return string|null In case of a transliterated lower case duplicate, the
     *   last one is returned, like database.
     */
    public function codeFromLabel($label, bool $strict = false): ?string
    {
        if ($this->codes === null) {
            $this->codes();
        }

        $label = (string) $label;

        if (isset($this->labelsToCodes[$label])) {
            return $this->labelsToCodes[$label];
        }

        if ($strict) {
            return null;
        }

        $cleanLabel = $this->adapter->stringToLowercaseAscii($label);
        return $this->cleanLabelsToCodes[$cleanLabel] ?? null;
    }

    /**
     *@todo The route doesn't exclude add/edit etc., so an action is required.
     *
     * {@inheritDoc}
     * @see \Omeka\Api\Representation\AbstractResourceRepresentation::url()
     */
    public function url($action = null, $canonical = false)
    {
        return parent::url($action ?? 'show', $canonical);
    }

    /**
     * Use slug instead of the id and force action "show" when empty.
     *
     * @todo The route doesn't exclude add/edit etc., so an action is required.
     *
     * {@inheritDoc}
     * @see \Omeka\Api\Representation\AbstractResourceRepresentation::adminUrl()
     */
    public function adminUrl($action = null, $canonical = false)
    {
        $url = $this->getViewHelper('Url');
        return $url(
            'admin/table-id',
            [
                'controller' => $this->getControllerName(),
                'action' => $action ?? 'show',
                'slug' => $this->slug(),
            ],
            ['force_canonical' => $canonical]
        );
    }

    /**
     * Remove diacritics from a string and set it lowercase.
     *
     * Mysql is case insensitive and skips diacritics so php should do the same.
     */
    public function stringToLowercaseAscii($string): string
    {
        return $this->adapter->stringToLowercaseAscii($string);
    }
}
