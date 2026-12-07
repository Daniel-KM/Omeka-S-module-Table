<?php declare(strict_types=1);

namespace Table\DataType;

use Laminas\View\Renderer\PhpRenderer;
use Omeka\Api\Adapter\AbstractEntityAdapter;
use Omeka\Api\Manager as ApiManager;
use Omeka\Api\Representation\ValueRepresentation;
use Omeka\DataType\AbstractDataType;
use Omeka\DataType\ValueAnnotatingInterface;
use Omeka\Entity\Value;
use Table\Api\Representation\TableRepresentation;

/**
 * Data type backed by a group of tables sharing a base slug.
 *
 * Stores the code as @value with no @language. Renders the label from the
 * sibling table matching the current locale (slug "<base>-<lang>"), with
 * fallback on the canonical table (slug equal to base).
 */
class Table extends AbstractDataType implements ValueAnnotatingInterface
{
    protected string $base;

    protected ApiManager $api;

    protected ?TableRepresentation $canonical = null;

    /**
     * Options of the select, built once for the form and the annotations.
     */
    protected ?array $formOptions = null;

    /**
     * Tables by language, null when the language has no sibling table.
     *
     * @var array
     */
    protected array $siblings = [];

    /**
     * All the tables by slug, read once for all the data types.
     *
     * @var \Table\Api\Representation\TableRepresentation[]|null
     */
    protected static ?array $tables = null;

    /**
     * Reset the tables read, for example after a change of a table.
     */
    public static function resetCache(): void
    {
        self::$tables = null;
    }

    /**
     * Get all the tables by slug.
     *
     * @return \Table\Api\Representation\TableRepresentation[]
     */
    public static function tables(ApiManager $api): array
    {
        if (self::$tables === null) {
            self::$tables = [];
            foreach ($api->search('tables')->getContent() as $table) {
                self::$tables[$table->slug()] = $table;
            }
        }
        return self::$tables;
    }

    /**
     * Get the table whose slug is the base, else the first table of the base.
     */
    public static function tableForBase(ApiManager $api, string $base): ?TableRepresentation
    {
        $tables = self::tables($api);
        if (isset($tables[$base])) {
            return $tables[$base];
        }
        foreach ($tables as $table) {
            if ($table->baseSlug() === $base) {
                return $table;
            }
        }
        return null;
    }

    public function __construct(string $base, ApiManager $api)
    {
        $this->base = $base;
        $this->api = $api;
    }

    public function getName()
    {
        return 'table:' . $this->base;
    }

    public function getLabel()
    {
        $canonical = $this->canonical();
        return $canonical ? $canonical->displayTitle() : $this->base;
    }

    public function getOptgroupLabel()
    {
        return 'Table'; // @translate
    }

    public function prepareForm(PhpRenderer $view)
    {
        $view->headScript()->appendFile($view->assetUrl('js/resource-form.js', 'Table'));
    }

    public function form(PhpRenderer $view)
    {
        if ($this->formOptions === null) {
            $canonical = $this->canonical();
            $this->formOptions = $canonical ? $this->valueOptions($canonical) : [];
        }
        $select = (new \Laminas\Form\Element\Select('table'))
            ->setValueOptions($this->formOptions)
            ->setEmptyOption('');
        $select
            ->setAttribute('data-value-key', '@value')
            ->setAttribute('class', 'table-data-type to-require')
            ->setAttribute('data-placeholder', $view->translate('Select a value…'));
        return $view->formSelect($select);
    }

    public function isValid(array $valueObject)
    {
        $value = $valueObject['@value'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return false;
        }
        $canonical = $this->canonical();
        return $canonical && $canonical->labelFromCode($value, true) !== null;
    }

    public function hydrate(array $valueObject, Value $value, AbstractEntityAdapter $adapter)
    {
        $value->setValue((string) $valueObject['@value']);
        $value->setLang(null);
        $value->setUri(null);
        $value->setValueResource(null);
    }

    public function render(PhpRenderer $view, ValueRepresentation $value)
    {
        return $view->escapeHtml($this->labelFor((string) $value->value(), $view));
    }

    public function toString(ValueRepresentation $value)
    {
        return $this->labelFor((string) $value->value(), null);
    }

    public function getJsonLd(ValueRepresentation $value)
    {
        return ['@value' => (string) $value->value()];
    }

    public function getFulltextText(PhpRenderer $view, ValueRepresentation $value)
    {
        return $this->labelFor((string) $value->value(), $view);
    }

    public function valueAnnotationPrepareForm(PhpRenderer $view)
    {
    }

    public function valueAnnotationForm(PhpRenderer $view)
    {
        return $this->form($view);
    }

    /**
     * Get the options of the select, with the ascendance for a tree table.
     *
     * The stored value is always the code alone: only the label displays the
     * hierarchy, so a table can become a tree without any data migration.
     */
    protected function valueOptions(TableRepresentation $table): array
    {
        if (!$table->isTree()) {
            return $table->codesAssociative();
        }
        $result = [];
        foreach ($table->flatTree() as $data) {
            $result[$data['code']] = $table->ascendanceFromCode($data['code']);
        }
        return $result;
    }

    protected function labelFor(string $code, ?PhpRenderer $view): string
    {
        $table = null;
        if ($view !== null) {
            $table = $this->sibling($view);
        }
        $table ??= $this->canonical();
        if (!$table) {
            return $code;
        }
        return $table->isTree()
            ? $table->ascendanceFromCode($code)
            : ($table->labelFromCode($code) ?? $code);
    }

    /**
     * Ordered list of language code candidates derived from the view locale.
     * Tries the two-letter primary code first, then the three-letter
     * terminologic code when known.
     */
    protected function resolveLangCandidates(PhpRenderer $view): array
    {
        try {
            $locale = (string) $view->plugin('lang')->__invoke();
        } catch (\Throwable $e) {
            $locale = '';
        }
        if ($locale === '') {
            return [];
        }
        $primary = strtolower(strtok($locale, '_-')) ?: '';
        $candidates = [];
        if ($primary !== '') {
            $candidates[] = $primary;
            if (isset(self::ISO_639_1_TO_2T[$primary])) {
                $candidates[] = self::ISO_639_1_TO_2T[$primary];
            }
            if (isset(self::ISO_639_1_TO_2B[$primary])) {
                $candidates[] = self::ISO_639_1_TO_2B[$primary];
            }
        }
        return $candidates;
    }

    /**
     * ISO 639-1 (alpha-2) to ISO 639-2 terminologic (alpha-3) mapping for the
     * most common UI locales. Used to find a sibling table whose lang is
     * declared with three letters.
     */
    private const ISO_639_1_TO_2T = [
        'ar' => 'ara', 'bg' => 'bul', 'bn' => 'ben', 'br' => 'bre',
        'ca' => 'cat', 'cs' => 'ces', 'cy' => 'cym', 'da' => 'dan',
        'de' => 'deu', 'el' => 'ell', 'en' => 'eng', 'es' => 'spa',
        'et' => 'est', 'eu' => 'eus', 'fa' => 'fas', 'fi' => 'fin',
        'fr' => 'fra', 'ga' => 'gle', 'gl' => 'glg', 'he' => 'heb',
        'hi' => 'hin', 'hr' => 'hrv', 'hu' => 'hun', 'id' => 'ind',
        'is' => 'isl', 'it' => 'ita', 'ja' => 'jpn', 'ka' => 'kat',
        'ko' => 'kor', 'la' => 'lat', 'lt' => 'lit', 'lv' => 'lav',
        'mk' => 'mkd', 'mn' => 'mon', 'nl' => 'nld', 'no' => 'nor',
        'oc' => 'oci', 'pl' => 'pol', 'pt' => 'por', 'ro' => 'ron',
        'ru' => 'rus', 'sk' => 'slk', 'sl' => 'slv', 'sq' => 'sqi',
        'sr' => 'srp', 'sv' => 'swe', 'th' => 'tha', 'tr' => 'tur',
        'uk' => 'ukr', 'vi' => 'vie', 'zh' => 'zho',
    ];

    /**
     * ISO 639-1 (alpha-2) to ISO 639-2 bibliographic (alpha-3) mapping for the
     * 22 languages that have both T and B forms. Used as a secondary lookup
     * when a sibling slug uses the historical bibliographic code.
     */
    private const ISO_639_1_TO_2B = [
        'bo' => 'tib', 'cs' => 'cze', 'cy' => 'wel', 'de' => 'ger',
        'el' => 'gre', 'eu' => 'baq', 'fa' => 'per', 'fr' => 'fre',
        'hy' => 'arm', 'is' => 'ice', 'ka' => 'geo', 'mi' => 'mao',
        'mk' => 'mac', 'ms' => 'may', 'my' => 'bur', 'nl' => 'dut',
        'ro' => 'rum', 'sk' => 'slo', 'sq' => 'alb', 'zh' => 'chi',
    ];

    protected function canonical(): ?TableRepresentation
    {
        return $this->canonical ??= self::tableForBase($this->api, $this->base);
    }

    /**
     * Get the sibling table of the language of the view, if any.
     */
    protected function sibling(PhpRenderer $view): ?TableRepresentation
    {
        $candidates = $this->resolveLangCandidates($view);
        $key = implode('|', $candidates);
        if (!array_key_exists($key, $this->siblings)) {
            $tables = self::tables($this->api);
            $this->siblings[$key] = null;
            foreach ($candidates as $lang) {
                if (isset($tables[$this->base . '-' . $lang])) {
                    $this->siblings[$key] = $tables[$this->base . '-' . $lang];
                    break;
                }
            }
        }
        return $this->siblings[$key];
    }
}
