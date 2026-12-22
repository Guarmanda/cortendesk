<?php

namespace App\Livewire\Concerns;

use App\Models\AuditConnection;
use App\Models\ConsoleAudit;
use Illuminate\Database\Eloquent\Collection;

trait ManagesConnectionSelection
{
    /** @var array<int, int|string> */
    public array $selectedConnectionIds = [];

    public bool $mergePreviewOpen = false;

    public bool $includeMergePauses = false;

    /** @var array<int, array<string, mixed>> */
    public array $mergePreview = [];

    public bool $deleteConnectionsConfirmOpen = false;

    public function updatedSelectedConnectionIds(): void
    {
        $this->mergePreviewOpen = false;
        $this->deleteConnectionsConfirmOpen = false;
        $this->resetErrorBag('connection_selection');
    }

    public function selectConnectionPage(array $ids): void
    {
        $this->authorizeConsole('audit', 'rw');
        $this->selectedConnectionIds = array_values(array_unique(array_map('intval', $ids)));
        $this->mergePreviewOpen = false;
        $this->deleteConnectionsConfirmOpen = false;
    }

    public function toggleConnectionPage(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $selected = array_values(array_unique(array_map('intval', $this->selectedConnectionIds)));
        if ($ids !== [] && count(array_diff($ids, $selected)) === 0) {
            $this->selectedConnectionIds = array_values(array_diff($selected, $ids));
        } else {
            $this->selectConnectionPage(array_values(array_unique(array_merge($selected, $ids))));
        }
        $this->mergePreviewOpen = false;
        $this->deleteConnectionsConfirmOpen = false;
    }

    public function clearConnectionSelection(): void
    {
        $this->selectedConnectionIds = [];
        $this->mergePreviewOpen = false;
        $this->deleteConnectionsConfirmOpen = false;
    }

    /** @return Collection<int, AuditConnection> */
    protected function selectedConnectionRows(): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selectedConnectionIds))));

        return $ids === []
            ? new Collection()
            : $this->query()->whereKey($ids)->orderBy('created_at')->orderBy('id')->get();
    }

    public function openConnectionMergePreview(): void
    {
        $this->authorizeConsole('audit', 'rw');
        $rows = $this->selectedConnectionRows();

        if ($rows->count() < 2) {
            $this->addError('connection_selection', __('logs.merge_select_at_least_two'));

            return;
        }

        $devices = $rows->map(fn (AuditConnection $row) => $row->rustdesk_id.'|'.$row->from_peer)->unique();
        if ($devices->count() !== 1) {
            $this->addError('connection_selection', __('logs.merge_different_devices'));

            return;
        }

        $this->resetErrorBag('connection_selection');
        $this->mergePreview = $this->buildMergePreview($rows);
        $this->mergePreviewOpen = true;
        $this->deleteConnectionsConfirmOpen = false;
    }

    public function updatedIncludeMergePauses(): void
    {
        if ($this->mergePreviewOpen) {
            $this->mergePreview = $this->buildMergePreview($this->selectedConnectionRows());
        }
    }

    /** @param Collection<int, AuditConnection> $rows */
    protected function buildMergePreview(Collection $rows): array
    {
        $rows = $rows->sortBy(fn (AuditConnection $row) => [$row->created_at?->timestamp ?? 0, $row->id])->values();
        $start = $rows->first()?->created_at;
        $ends = $rows->map(fn (AuditConnection $row) => $row->closed_at?->timestamp)->filter();
        $hasOpen = $rows->contains(fn (AuditConnection $row) => $row->closed_at === null);
        $end = $ends->isNotEmpty() ? $rows->whereNotNull('closed_at')->sortByDesc('closed_at')->first()?->closed_at : null;
        if ($hasOpen && $this->includeMergePauses) {
            $end = now();
        }
        $intervals = [];

        foreach ($rows as $row) {
            if (! $row->closed_at) {
                continue;
            }
            $intervals[] = $this->includeMergePauses
                ? [$row->created_at->timestamp, $row->closed_at->timestamp]
                : [$row->created_at->timestamp, $row->closed_at->timestamp];
        }

        if ($this->includeMergePauses && $start && $end) {
            $intervals = [[
                $start->timestamp,
                $end->timestamp,
            ]];
        } else {
            $intervals = $this->mergeIntervalList($intervals);
        }

        $total = collect($intervals)->sum(fn (array $interval) => max(0, $interval[1] - $interval[0]));

        return [[
            'count' => $rows->count(),
            'from_peer' => (string) $rows->first()->from_peer,
            'rustdesk_id' => (string) $rows->first()->rustdesk_id,
            'start' => $start?->toDateTimeString(),
            'end' => $end?->toDateTimeString(),
            'seconds' => (int) $total,
            'include_pauses' => $this->includeMergePauses,
        ]];
    }

    public function confirmConnectionMerge(): void
    {
        $this->authorizeConsole('audit', 'rw');
        $rows = $this->selectedConnectionRows()->sortBy(fn (AuditConnection $row) => [$row->created_at?->timestamp ?? 0, $row->id])->values();
        if ($rows->count() < 2) {
            $this->addError('connection_selection', __('logs.merge_select_at_least_two'));

            return;
        }
        if ($rows->map(fn (AuditConnection $row) => $row->rustdesk_id.'|'.$row->from_peer)->unique()->count() !== 1) {
            $this->addError('connection_selection', __('logs.merge_different_devices'));

            return;
        }

        $keeper = $rows->first();
        $closedRows = $rows->whereNotNull('closed_at');
        $lastClosed = $closedRows->sortByDesc('closed_at')->first()?->closed_at;
        $hasOpen = $rows->contains(fn (AuditConnection $row) => $row->closed_at === null);

        $intervals = [];
        foreach ($rows as $row) {
            if ($row->closed_at) {
                $intervals[] = [
                    $row->created_at->timestamp,
                    $row->closed_at->timestamp,
                ];
            }
        }
        $mergeEnd = $hasOpen ? now() : $lastClosed;
        if ($this->includeMergePauses && $rows->first()->created_at && $mergeEnd) {
            $intervals = [[
                $rows->first()->created_at->timestamp,
                $mergeEnd->timestamp,
            ]];
        } else {
            $intervals = $this->mergeIntervalList($intervals);
        }

        $notes = $rows->pluck('note')->filter(fn ($note) => trim((string) $note) !== '')
            ->map(fn ($note) => trim((string) $note))->unique()->values();
        $authors = $rows->pluck('note_user_id')->filter()->unique()->values();
        $noteUserId = $authors->count() === 1 ? $authors->first() : null;
        $notedAt = $rows->map(fn (AuditConnection $row) => $row->noted_at)->filter()->sortDesc()->first();

        $keeper->forceFill([
            'action' => $hasOpen ? 'new' : 'close',
            'created_at' => $rows->first()->created_at,
            'closed_at' => $hasOpen ? null : $lastClosed,
            'note' => $notes->isEmpty() ? null : $notes->join("\n"),
            'note_user_id' => $noteUserId,
            'noted_at' => $notes->isEmpty() ? null : $notedAt,
            'merged_intervals' => $intervals,
            'merged_log_ids' => $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
        ])->save();

        $deleteIds = array_values(array_diff(
            $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            [(int) $keeper->id],
        ));
        AuditConnection::query()->whereKey($deleteIds)->delete();

        ConsoleAudit::record(
            'audit.connection-merge',
            'Merged '.$rows->count().' connection logs',
            'connection',
            (string) $keeper->rustdesk_id,
        );

        $this->clearConnectionSelection();
        $this->mergePreviewOpen = false;
    }

    /** @param array<int, array{int, int}> $intervals */
    private function mergeIntervalList(array $intervals): array
    {
        usort($intervals, fn (array $a, array $b) => $a[0] <=> $b[0] ?: $a[1] <=> $b[1]);
        $merged = [];
        foreach ($intervals as [$start, $end]) {
            if ($merged === []) {
                $merged[] = [$start, $end];
                continue;
            }
            $last = array_key_last($merged);
            if ($start <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $end);
            } else {
                $merged[] = [$start, $end];
            }
        }

        return $merged;
    }

    public function openConnectionDeleteConfirmation(): void
    {
        $this->authorizeConsole('audit', 'rw');
        $count = $this->selectedConnectionRows()->count();
        if ($count === 0) {
            $this->addError('connection_selection', __('logs.delete_select_at_least_one'));

            return;
        }
        $this->mergePreviewOpen = false;
        $this->deleteConnectionsConfirmOpen = true;
    }

    public function closeConnectionDeleteConfirmation(): void
    {
        $this->deleteConnectionsConfirmOpen = false;
    }

    public function deleteSelectedConnections(): void
    {
        $this->authorizeConsole('audit', 'rw');
        $rows = $this->selectedConnectionRows();
        $count = $rows->count();
        if ($count === 0) {
            $this->closeConnectionDeleteConfirmation();

            return;
        }

        AuditConnection::query()->whereKey($rows->pluck('id')->all())->delete();
        ConsoleAudit::record(
            'audit.connection-delete',
            'Deleted '.$count.' connection log(s)',
            'connection',
            '',
        );
        $this->clearConnectionSelection();
        $this->closeConnectionDeleteConfirmation();
    }
}
