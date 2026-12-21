<?php

namespace App\Livewire\Concerns;

use App\Models\AuditConnection;
use App\Models\ConsoleAudit;

trait EditsConnectionNotes
{
    public ?int $editingConnectionNoteId = null;

    public string $connectionNote = '';

    public function openConnectionNote(int $id): void
    {
        $this->authorizeConsole('audit', 'rw');

        $row = $this->findConnectionNoteRow($id);
        $this->editingConnectionNoteId = $row->id;
        $this->connectionNote = (string) ($row->note ?? '');
    }

    public function saveConnectionNote(): void
    {
        $this->authorizeConsole('audit', 'rw');

        if (! $this->editingConnectionNoteId) {
            return;
        }

        $this->validate([
            'connectionNote' => ['nullable', 'string', 'max:'.AuditConnection::NOTE_MAX_LENGTH],
        ]);

        $row = $this->findConnectionNoteRow($this->editingConnectionNoteId);
        $note = trim($this->connectionNote);
        $note = mb_substr($note, 0, AuditConnection::NOTE_MAX_LENGTH);
        $note = $note === '' ? null : $note;

        $row->update([
            'note' => $note,
            'note_user_id' => auth()->id(),
            'noted_at' => $note === null ? null : now(),
        ]);

        ConsoleAudit::record(
            'audit.connection-note-update',
            'Updated connection note for session '.$row->id,
            'connection',
            (string) $row->id,
        );

        $this->closeConnectionNote();
    }

    public function closeConnectionNote(): void
    {
        $this->editingConnectionNoteId = null;
        $this->connectionNote = '';
    }

    abstract protected function findConnectionNoteRow(int $id): AuditConnection;
}
