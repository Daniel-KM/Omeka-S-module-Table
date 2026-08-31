<?php declare(strict_types=1);

namespace Table\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Omeka\Entity\AbstractEntity;

/**
 * The index "idx_table_code" cannot be unique: a code may have multiple labels.
 * Anyway, if unique, there is a duplicate issue on update (mysql is not sql).
 *
 * For index: most of the time, we look the code from the label or the label
 * from the code in a specific table.
 *
 * @Entity
 * @Table(
 *     name="table_code",
 *     indexes={
 *         @Index(
 *             name="idx_table_code",
 *             columns={
 *                 "table_id", "code"
 *             }
 *         ),
 *         @Index(
 *             name="idx_table_parent",
 *             columns={
 *                 "table_id", "parent_id"
 *             }
 *         )
 *     }
 * )
 */
class Code extends AbstractEntity
{
    /**
     * @var int
     *
     * @Id
     * @Column(
     *     type="integer"
     * )
     * @GeneratedValue
     */
    protected $id;

    /**
     * @ManyToOne(
     *     targetEntity="Table\Entity\Table",
     *     inversedBy="codes"
     * )
     * @JoinColumn(
     *     nullable=false,
     *     onDelete="CASCADE"
     * )
     */
    protected $table;

    /**
     * @var string
     *
     * @Column(
     *     length=190,
     *     nullable=false
     * )
     */
    protected $code;

    /**
     * @var string
     *
     * @Column(
     *     type="text",
     *     nullable=false
     * )
     */
    protected $label;

    /**
     * The parent is null for the codes of the first level and for all codes of
     * a table that is not a tree.
     *
     * @ManyToOne(
     *     targetEntity="Table\Entity\Code",
     *     inversedBy="children"
     * )
     * @JoinColumn(
     *     nullable=true,
     *     onDelete="CASCADE"
     * )
     */
    protected $parent;

    /**
     * @var \Doctrine\Common\Collections\ArrayCollection
     *
     * @OneToMany(
     *     targetEntity="Table\Entity\Code",
     *     mappedBy="parent"
     * )
     * @OrderBy(
     *     {
     *         "position"="ASC",
     *         "code"="ASC"
     *     }
     * )
     */
    protected $children;

    /**
     * The position orders the codes inside their level. It is null when the
     * table is not a tree, so the default order by code applies.
     *
     * @var int|null
     *
     * @Column(
     *     type="integer",
     *     nullable=true
     * )
     */
    protected $position;

    public function __construct()
    {
        $this->children = new ArrayCollection();
    }

    public function getId()
    {
        return $this->id;
    }

    public function setTable(Table $table): self
    {
        $this->table = $table;
        return $this;
    }

    public function getTable(): Table
    {
        return $this->table;
    }

    public function setCode(string $code): self
    {
        $this->code = $code;
        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;
        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setParent(?Code $parent = null): self
    {
        $this->parent = $parent;
        return $this;
    }

    public function getParent(): ?Code
    {
        return $this->parent;
    }

    /**
     * @return \Doctrine\Common\Collections\ArrayCollection|\Doctrine\ORM\PersistentCollection
     */
    public function getChildren()
    {
        return $this->children;
    }

    public function setPosition(?int $position): self
    {
        $this->position = $position;
        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }
}
