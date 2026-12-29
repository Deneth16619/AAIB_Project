{{-- approvals (paginated), empty (text) --}}
@php use App\Support\Settings; @endphp
<div class="table-wrap">
    <table>
        <thead><tr><th>Request</th><th>From</th><th>Office</th><th>Status</th><th>Sent</th><th>Actions</th></tr></thead>
        <tbody>
            @forelse ($approvals as $approval)
                @php $step = $approval->steps->firstWhere('step_order', $approval->current_step); @endphp
                <tr>
                    <td>{{ $approval->title }}</td>
                    <td>{{ $approval->requester->name }}</td>
                    <td>{{ $approval->office?->name ?? 'All offices' }}</td>
                    <td>
                        {{ $approval->status->name }}
                        @if ($approval->status === App\Enums\ApprovalStatus::Pending)
                            <div class="text-sm">Step {{ $approval->current_step }} of {{ $approval->steps->count() }}: {{ $step?->approver?->name ?? $step?->role?->name }}</div>
                        @endif
                    </td>
                    <td>{{ Settings::dateTime($approval->created_at) }}</td>
                    <td><a class="btn" href="{{ route('core.approvals.show', $approval) }}" aria-label="Open {{ $approval->title }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="6">{{ $empty }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $approvals->links() }}</div>
