<?php

declare(strict_types=1);

namespace Thallo\Contracts\Themes;

/**
 * What a search for blocks that a change would hide has found so far ({@see ContentLossSearch}), and some of
 * the places by row. The rows name content, so they are answered only after {@see ContentLossTitles} has taken
 * away those that the user may not read; it adds the titles and links too.
 *
 * @phpstan-type Row array{workspace: string, source: string, id: string, locale: ?string, blocks: list<string>,
 *     seen: bool, scheduled_for: ?string, title: ?string, link: ?string, workspace_name: ?string}
 */
final readonly class ContentLoss
{
    /**
     * @param string $search its id. It stands for one list: what is complete is never changed under it
     * @param string $about which change it is for, as whoever started it said
     * @param int $progress 0–100; 100 only when it is complete
     * @param array<string,string> $blocks slug => label, of every block that the change hides
     * @param array{seen: int, drafts: int, saved_sections: int} $totals places, not blocks; `seen` are those
     *        visitors see, and `drafts` those that no schedule publishes
     * @param list<Row> $rows places, in an order that stays the same, what visitors see first; `blocks` are
     *        labels. `workspace` is its uuid, for whoever has the object: {@see toArray()} says its name, where
     *        the row has one
     * @param bool $asks whether visitors would lose anything, so that somebody has to confirm it
     * @param array<string,int> $places workspace => how many places it has, whichever of them are in the rows
     * @param int $rowsHidden how many of all the places this user gets no row for
     */
    public function __construct(
        public string $search,
        public string $about,
        public bool $complete,
        public int $progress,
        public array $blocks,
        public array $totals,
        public array $rows,
        public bool $asks,
        public array $places = [],
        public int $rowsHidden = 0,
    ) {
    }

    /** @param list<Row> $rows */
    public function withRows(array $rows, int $hidden): self
    {
        return new self(
            $this->search,
            $this->about,
            $this->complete,
            $this->progress,
            $this->blocks,
            $this->totals,
            $rows,
            $this->asks,
            $this->places,
            $hidden,
        );
    }

    /** For whoever may not be told of any place, or where nobody can say whether they may. */
    public function withoutRows(): self
    {
        return $this->withRows([], array_sum($this->places));
    }

    /** @return array<string,mixed> as the admin API answers it */
    public function toArray(): array
    {
        return [
            'search' => $this->search,
            'complete' => $this->complete,
            'progress' => $this->progress,
            'asks' => $this->asks,
            'blocks' => (object) $this->blocks,
            'totals' => $this->totals,
            'rows' => array_map(
                static fn (array $row): array => ['workspace' => $row['workspace_name']]
                    + array_diff_key($row, ['workspace_name' => true]),
                $this->rows,
            ),
            'rows_hidden' => $this->rowsHidden,
        ];
    }
}
