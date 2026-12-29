@extends('layouts.app')

@section('title', 'Approval request')

@php use App\Support\Settings; @endphp

@section('content')
    @include('core.partials.errors')

    <section class="card">
        <h2>{{ $approval->title }}</h2>
        <dl class="facts">
            <div><dt>Status</dt><dd>{{ $approval->status->name }}</dd></div>
            <div><dt>From</dt><dd>{{ $approval->requester->name }}</dd></div>
            <div><dt>Office</dt><dd>{{ $approval->office?->name ?? 'All offices' }}</dd></div>
            <div><dt>Sent</dt><dd>{{ Settings::dateTime($approval->created_at) }}</dd></div>
            @if ($approval->completed_at)<div><dt>Closed</dt><dd>{{ Settings::dateTime($approval->completed_at) }}</dd></div>@endif
            @if ($approval->approvable_type)<div><dt>Record</dt><dd>{{ Str::headline(class_basename($approval->approvable_type)) }} #{{ $approval->approvable_id }}</dd></div>@endif
        </dl>
        @if ($approval->reason)
            <p class="mt-4 whitespace-pre-line">{{ $approval->reason }}</p>
        @endif
        @if ($canCancel)
            <form class="mt-4" method="POST" action="{{ route('core.approvals.cancel', $approval) }}">
                @csrf
                <button class="btn" type="submit">Cancel request</button>
            </form>
        @endif
    </section>

    <section class="card">
        <h2>Steps</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Step</th><th>Who decides</th><th>Status</th><th>Decided by</th><th>Time</th><th>Comment</th></tr></thead>
                <tbody>
                    @foreach ($approval->steps as $step)
                        <tr>
                            <td>{{ $step->step_order }}</td>
                            <td>{{ $step->approver?->name ?? $step->role?->name }}</td>
                            <td>{{ $step->status->name }}</td>
                            <td>{{ $step->decider?->name }}</td>
                            <td>{{ Settings::dateTime($step->decided_at) }}</td>
                            <td class="whitespace-pre-line">{{ $step->comment }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if ($canDecide)
        <section class="card max-w-xl">
            <h2>Your decision</h2>
            <form method="POST" action="{{ route('core.approvals.approve', $approval) }}">
                @csrf
                <input type="hidden" name="step" value="{{ $approval->current_step }}">
                @include('core.partials.textarea', ['name' => 'comment', 'label' => 'Comment (required to reject)'])
                <div class="mt-6 flex items-center gap-3">
                    <button class="btn btn-primary" type="submit">Approve</button>
                    <button class="btn py-2" type="submit" formaction="{{ route('core.approvals.reject', $approval) }}">Reject</button>
                </div>
            </form>
        </section>
    @endif
@endsection
