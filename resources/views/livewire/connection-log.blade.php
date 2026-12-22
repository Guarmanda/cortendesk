<div>
    <div class="card">

        {{-- Toolbar --}}
        <div class="rd-toolbar">
            <div class="rd-toolbar-search">
                <div class="input-group">
                    <span class="input-group-text"><i class="ri-search-line"></i></span>
                    <input type="search" autocomplete="off" data-1p-ignore data-lpignore="true" data-bwignore data-form-type="other" class="form-control" placeholder="{{ \App\Support\SearchHint::placeholder(__('logs.search_device_id_from_ip')) }}"
                           wire:model.live.debounce.300ms="search">
                </div>
            </div>
            <input type="date" class="form-control rd-toolbar-filter" wire:model.live="dateFrom" aria-label="{{ __('logs.from_date') }}">
            <input type="date" class="form-control rd-toolbar-filter" wire:model.live="dateTo" aria-label="{{ __('logs.to_date') }}">
            <select class="form-select rd-toolbar-filter" wire:model.live="path" aria-label="{{ __('logs.conn_path') }}">
                <option value="">{{ __('logs.all_paths') }}</option>
                <option value="relay">{{ __('logs.path_relay') }}</option>
                <option value="direct">{{ __('logs.path_direct') }}</option>
                <option value="lan">{{ __('logs.path_lan') }}</option>
                <option value="unknown">{{ __('logs.path_unknown') }}</option>
            </select>
            <select class="form-select rd-toolbar-filter" wire:model.live="connectionAddressBookId" aria-label="{{ __('address_books.select_address_book') }}">
                @foreach ($addressBooks as $book)
                    <option value="{{ $book->id }}">
                        {{ $book->name }}@if ($book->is_personal && $book->owner) — {{ $book->owner->username }}@endif
                    </option>
                @endforeach
            </select>
            <select class="form-select rd-toolbar-narrow" wire:model.live="perPage" aria-label="{{ __('logs.rows_per_page') }}">
                <option value="20">20</option>
                <option value="50">50</option>
                <option value="100">100</option>
            </select>
            <div class="rd-toolbar-actions">
                @if ($canEditConnectionNotes)
                    <button type="button" class="btn btn-outline-light" wire:click="openConnectionMergePreview"
                            @disabled(count($selectedConnectionIds) < 2)>
                        <i class="ri-node-tree me-1"></i>{{ __('logs.merge_selected') }}
                    </button>
                    <button type="button" class="btn btn-outline-danger" wire:click="openConnectionDeleteConfirmation"
                            @disabled(count($selectedConnectionIds) === 0)>
                        <i class="ri-delete-bin-line me-1"></i>{{ __('common.delete') }}
                    </button>
                @endif
                <button type="button" class="btn btn-outline-light" wire:click="resetFilters">{{ __('common.reset') }}</button>
                <button type="button" class="btn btn-primary" wire:click="export">
                    <i class="ri-download-2-line"></i>{{ __('common.export_csv') }}
                </button>
            </div>
        </div>
        @error('connection_selection') <div class="alert alert-danger mx-3 mb-3">{{ $message }}</div> @enderror

        {{-- Desktop table (md and up) --}}
        <div class="table-responsive d-none d-md-block">
            <table class="table table-hover table-centered mb-0">
                <thead>
                <tr>
                    <th class="text-center" style="width:42px;">
                        <input type="checkbox" class="form-check-input" aria-label="{{ __('logs.select_all_connections') }}"
                               @checked(count($connections) > 0 && count(array_intersect($selectedConnectionIds, $connections->pluck('id')->map(fn ($id) => (int) $id)->all())) === count($connections))
                               wire:click="toggleConnectionPage([{{ $connections->pluck('id')->join(',') }}])">
                    </th>
                    <th>{{ __('logs.when') }}</th>
                    <th>{{ __('logs.controlled_device') }}</th>
                    <th>{{ __('common.from') }}</th>
                    <th>{{ __('common.type') }}</th>
                    <th>{{ __('logs.conn_path') }}</th>
                    <th>{{ __('common.ip') }}</th>
                    <th>{{ __('logs.duration') }}</th>
                    <th>{{ __('common.note') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($connections as $conn)
                    <tr wire:key="c{{ $conn->id }}">
                        <td class="text-center">
                            @if ($canEditConnectionNotes)
                                <input type="checkbox" class="form-check-input" value="{{ $conn->id }}"
                                       wire:model.live="selectedConnectionIds"
                                       aria-label="{{ __('logs.select_connection') }}">
                            @endif
                        </td>
                        <td>
                            <span title="{{ $conn->created_at }}">{{ $conn->created_at?->diffForHumans() }}</span>
                        </td>
                        <td><span class="fw-semibold">{{ $conn->rustdesk_id }}</span>
                            @if (($addressBookEntries->get($conn->rustdesk_id)['name'] ?? '') || $conn->controlledDevice?->alias)
                                <span class="rd-cell-sub">{{ ($addressBookEntries->get($conn->rustdesk_id)['name'] ?? '') ?: $conn->controlledDevice?->alias }}</span>
                            @endif
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                @foreach (($addressBookEntries->get($conn->rustdesk_id)['tags'] ?? collect()) as $tag)
                                    @php $hex = \App\Livewire\AddressBookManager::colorToHex($tag['color']); @endphp
                                    <span class="badge {{ \App\Livewire\AddressBookManager::chipTextClass($hex) }}" style="background-color: {{ $hex }};">{{ $tag['name'] }}</span>
                                @endforeach
                            </div>
                        </td>
                        <td>
                            <span class="rd-cell-title">{{ $conn->from_peer ?: '—' }}</span>
                            @if ($addressBookEntries->get($conn->from_peer)['name'] ?? '')
                                <span class="rd-cell-sub">{{ $addressBookEntries->get($conn->from_peer)['name'] }}</span>
                            @endif
                            @if ($conn->from_name)
                                <span class="rd-cell-sub">{{ $conn->from_name }}</span>
                            @endif
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                @foreach (($addressBookEntries->get($conn->from_peer)['tags'] ?? collect()) as $tag)
                                    @php $hex = \App\Livewire\AddressBookManager::colorToHex($tag['color']); @endphp
                                    <span class="badge {{ \App\Livewire\AddressBookManager::chipTextClass($hex) }}" style="background-color: {{ $hex }};">{{ $tag['name'] }}</span>
                                @endforeach
                            </div>
                        </td>
                        <td>
                            <x-conn-type :type="$conn->conn_type" icon/>
                        </td>
                        <td><x-conn-path :conn="$conn"/></td>
                        <td class="rd-mono text-nowrap">{{ $conn->ip ?: '—' }}</td>
                        <td>
                            @if ($conn->closed_at)
                                <span title="{{ __('logs.closed_time', ['time' => $conn->closed_at]) }}">
                                    {{ \App\Support\SessionTime::format($conn->effectiveSecondsIn()) }}
                                </span>
                            @else
                                <span class="badge bg-success-subtle text-success"><i class="rd-dot"></i>{{ __('common.active') }}</span>
                            @endif
                        </td>
                        <td class="rd-conn-note">
                            @if ($conn->note)
                                <span class="rd-cell-sub text-truncate" title="{{ $conn->note }}">{{ $conn->note }}</span>
                                @if ($conn->noteUser)
                                    <span class="rd-cell-sub">{{ $conn->noteUser->username }}</span>
                                @endif
                            @else
                                <span class="text-muted">—</span>
                            @endif
                            @if ($canEditConnectionNotes)
                                <button type="button" class="btn btn-link btn-sm px-0 rd-cell-sub"
                                        wire:click="openConnectionNote({{ $conn->id }})"
                                        title="{{ __('logs.edit_connection_note') }}">
                                    <i class="ri-pencil-line"></i> {{ __('common.edit') }}
                                </button>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" class="rd-empty-cell">
                            <div class="rd-empty">
                                <div class="rd-empty-icon"><i class="ri-remote-control-line"></i></div>
                                <p class="rd-empty-title">{{ __('logs.no_connections_match_your_filters') }}</p>
                                <p class="rd-empty-text">{{ __('logs.sessions_appear_here_as_soon') }}</p>
                                <button type="button" class="btn btn-sm btn-outline-light" wire:click="resetFilters">{{ __('common.clear_filters') }}</button>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        {{-- Mobile card list (below md) --}}
        <div class="d-md-none rd-cardlist">
            @forelse ($connections as $conn)
                <div class="rd-mini" wire:key="mc{{ $conn->id }}">
                    @if ($canEditConnectionNotes)
                        <div class="form-check mb-2">
                            <input type="checkbox" class="form-check-input" id="mc-{{ $conn->id }}" value="{{ $conn->id }}"
                                   wire:model.live="selectedConnectionIds">
                            <label class="form-check-label" for="mc-{{ $conn->id }}">{{ __('logs.select_connection') }}</label>
                        </div>
                    @endif
                    <div class="rd-mini-head">
                        <div class="min-width-0">
                            <span class="rd-mini-title">{{ $conn->rustdesk_id }}</span>
                            @if (($addressBookEntries->get($conn->rustdesk_id)['name'] ?? '') || $conn->controlledDevice?->alias)
                                <span class="rd-cell-sub">{{ ($addressBookEntries->get($conn->rustdesk_id)['name'] ?? '') ?: $conn->controlledDevice?->alias }}</span>
                            @endif
                            <span class="rd-mini-sub">
                                {{ __('logs.from_peer', ['peer' => $conn->from_peer ?: '—']) }}@if ($addressBookEntries->get($conn->from_peer)['name'] ?? '') · {{ $addressBookEntries->get($conn->from_peer)['name'] }}@endif @if ($conn->from_name)({{ $conn->from_name }})@endif
                            </span>
                        </div>
                        @if ($conn->closed_at)
                            <span class="badge bg-secondary-subtle text-secondary">
                                {{ $conn->closed_at->shortAbsoluteDiffForHumans($conn->created_at, 2) }}
                            </span>
                        @else
                            <span class="badge bg-success-subtle text-success"><i class="rd-dot"></i>{{ __('common.active') }}</span>
                        @endif
                    </div>
                    <div class="mt-1 d-flex flex-wrap gap-1">
                        @foreach (($addressBookEntries->get($conn->rustdesk_id)['tags'] ?? collect())->concat($addressBookEntries->get($conn->from_peer)['tags'] ?? collect()) as $tag)
                            @php $hex = \App\Livewire\AddressBookManager::colorToHex($tag['color']); @endphp
                            <span class="badge {{ \App\Livewire\AddressBookManager::chipTextClass($hex) }}" style="background-color: {{ $hex }};">{{ $tag['name'] }}</span>
                        @endforeach
                    </div>
                    <div class="rd-mini-foot">
                        <x-conn-type :type="$conn->conn_type"/>
                        <x-conn-path :conn="$conn" hide-unknown/>
                        <span class="rd-mini-sub text-end">
                            {{ $conn->ip ?: '—' }} · {{ $conn->created_at?->diffForHumans(short: true) }}
                        </span>
                    </div>
                    @if ($conn->note)
                        {{-- One line: .rd-conn-note-full keeps newlines, so template whitespace would show. --}}
                        <div class="rd-mini-sub rd-conn-note-full"><i class="ri-sticky-note-line"></i> {{ $conn->note }}@if ($conn->noteUser) · {{ $conn->noteUser->username }}@endif</div>
                    @endif
                    @if ($canEditConnectionNotes)
                        <button type="button" class="btn btn-link btn-sm px-0"
                                wire:click="openConnectionNote({{ $conn->id }})"
                                title="{{ __('logs.edit_connection_note') }}">
                            <i class="ri-pencil-line"></i> {{ __('common.edit') }}
                        </button>
                    @endif
                </div>
            @empty
                <div class="rd-empty">
                    <div class="rd-empty-icon"><i class="ri-remote-control-line"></i></div>
                    <p class="rd-empty-title">{{ __('logs.no_connections_match_your_filters') }}</p>
                    <p class="rd-empty-text">{{ __('logs.sessions_appear_here_as_soon') }}</p>
                    <button type="button" class="btn btn-sm btn-outline-light" wire:click="resetFilters">{{ __('common.clear_filters') }}</button>
                </div>
            @endforelse
        </div>

        <div class="rd-tablefoot">
            <span>{{ __('common.showing_from_to_of_total', ['from' => $connections->firstItem() ?? 0, 'to' => $connections->lastItem() ?? 0, 'total' => $connections->total()]) }}</span>
            {{ $connections->links() }}
        </div>
    </div>

    @if ($editingConnectionNoteId)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="connection-note-title"
             style="background: rgba(0,0,0,.6);" wire:keydown.escape="closeConnectionNote">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form wire:submit="saveConnectionNote">
                        <div class="modal-header">
                            <h5 class="modal-title" id="connection-note-title">{{ __('logs.edit_connection_note') }}</h5>
                            <button type="button" class="btn-close" wire:click="closeConnectionNote" aria-label="{{ __('common.close') }}"></button>
                        </div>
                        <div class="modal-body">
                            <label class="form-label" for="connection-note">{{ __('logs.connection_note') }}</label>
                            <textarea id="connection-note" rows="5" maxlength="{{ \App\Models\AuditConnection::NOTE_MAX_LENGTH }}"
                                      class="form-control @error('connectionNote') is-invalid @enderror"
                                      wire:model="connectionNote"></textarea>
                            @error('connectionNote') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" wire:click="closeConnectionNote">{{ __('common.cancel') }}</button>
                            <button type="submit" class="btn btn-primary">{{ __('common.save') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    @if ($mergePreviewOpen)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="merge-connections-title"
             style="background: rgba(0,0,0,.6);" wire:keydown.escape="clearConnectionSelection">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="merge-connections-title">{{ __('logs.preview_merge') }}</h5>
                        <button type="button" class="btn-close" wire:click="clearConnectionSelection" aria-label="{{ __('common.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        @foreach ($mergePreview as $preview)
                            <div class="alert alert-secondary">
                                <div><strong>{{ __('logs.controlled_device') }}:</strong> {{ $preview['rustdesk_id'] }}</div>
                                <div><strong>{{ __('logs.from_peer', ['peer' => $preview['from_peer']]) }}</strong></div>
                                <div>{{ $preview['count'] }} {{ __('logs.selected_sessions') }}</div>
                                <div>{{ __('logs.merge_from') }} {{ $preview['start'] }} {{ __('logs.merge_to') }} {{ $preview['end'] ?? __('common.active') }}</div>
                                <div><strong>{{ __('logs.effective_duration') }}:</strong> {{ \App\Support\SessionTime::format($preview['seconds']) }}</div>
                            </div>
                        @endforeach
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="include-merge-pauses"
                                   wire:model.live="includeMergePauses">
                            <label class="form-check-label" for="include-merge-pauses">{{ __('logs.include_merge_pauses') }}</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" wire:click="clearConnectionSelection">{{ __('common.cancel') }}</button>
                        <button type="button" class="btn btn-primary" wire:click="confirmConnectionMerge">
                            <i class="ri-node-tree me-1"></i>{{ __('logs.merge_confirm') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($deleteConnectionsConfirmOpen)
        <div class="modal fade show d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="delete-connections-title"
             style="background: rgba(0,0,0,.6);" wire:keydown.escape="closeConnectionDeleteConfirmation">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="delete-connections-title">{{ __('logs.delete_selected_connections') }}</h5>
                        <button type="button" class="btn-close" wire:click="closeConnectionDeleteConfirmation" aria-label="{{ __('common.close') }}"></button>
                    </div>
                    <div class="modal-body">
                        {{ __('logs.delete_selected_connections_confirm', ['count' => count($selectedConnectionIds)]) }}
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" wire:click="closeConnectionDeleteConfirmation">{{ __('common.cancel') }}</button>
                        <button type="button" class="btn btn-danger" wire:click="deleteSelectedConnections">{{ __('common.delete') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
