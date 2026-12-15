@extends('layouts.librenmsv1')
@php
// The policy form is gated on `manage iapm policies` (it binds default_receiver),
// so link the policy name only for users who can actually open it.
$iapmCanManagePolicies = (bool) auth()->user()?->can('manage iapm policies');
// P2-7: the tab said "IAPM Incidents", the heading said "Active Incidents", the
// default filter was "Open incidents", and the list happily showed acknowledged
// rows. All three now describe the same thing, and the heading follows whatever
// filter is actually applied.
$iapmState = (string) request('state', '');
$iapmSeverity = (string) request('severity', '');
$iapmHeading = match (true) {
    $iapmState === 'all' => 'All incidents',
    $iapmState !== '' => ucfirst($iapmState).' incidents',
    default => 'Open incidents',
};
if ($iapmSeverity !== '') {
    $iapmHeading .= ' — '.$iapmSeverity;
}
if (request('escalation') === 'pending') {
    $iapmHeading .= ' awaiting escalation';
}
@endphp
@section('title','IAPM '.$iapmHeading)
@section('content')
<div class="container-fluid">@include('iapm::partials.nav')
<h1 class="iapm-page-title">{{ $iapmHeading }}</h1>
<p class="iapm-hint">
    @if($iapmState === '')
        Everything not yet recovered &mdash; pending, active, acknowledged and suppressed. Choose a state below to narrow it, or <a href="{{ request()->fullUrlWithQuery(['state'=>'all','page'=>1]) }}">show recovered incidents too</a>.
    @elseif($iapmState === 'all')
        Every incident, including recovered ones.
    @else
        Filtered to <strong>{{ $iapmState }}</strong> incidents only.
    @endif
</p>

<div class="iapm-toolbar">
    <form class="form-inline" method="get">
        <label class="sr-only" for="iapm-f-state">State</label><select name="state" id="iapm-f-state" class="form-control input-sm"><option value="">Open incidents</option><option value="all" @selected(request('state')==='all')>All states</option>@foreach(['active','pending','acknowledged','suppressed','recovered'] as $v)<option @selected(request('state')===$v)>{{ $v }}</option>@endforeach</select>
        {{-- P0-3: every Overview KPI tile links here with a filter that reproduces
             exactly what it counted, so each one needs a visible, adjustable control. --}}
        <label class="sr-only" for="iapm-f-severity">Severity</label><select name="severity" id="iapm-f-severity" class="form-control input-sm"><option value="">Any severity</option>@foreach(['critical','warning','info'] as $v)<option @selected(request('severity')===$v)>{{ $v }}</option>@endforeach</select>
        <label class="sr-only" for="iapm-f-reason">Suppression reason</label><select name="suppression_reason" id="iapm-f-reason" class="form-control input-sm"><option value="">Any suppression reason</option>@foreach($suppressionReasons as $v)<option value="{{ $v }}" @selected(request('suppression_reason')===$v)>{{ str_replace('_',' ',$v) }}</option>@endforeach</select>
        <label class="sr-only" for="iapm-f-recovered">Recovered within</label><select name="recovered_within" id="iapm-f-recovered" class="form-control input-sm"><option value="">Recovered: any time</option>@foreach([1=>'last hour',24=>'last 24 hours',168=>'last 7 days'] as $hours=>$label)<option value="{{ $hours }}" @selected((string) request('recovered_within')===(string) $hours)>Recovered: {{ $label }}</option>@endforeach</select>
        <label class="sr-only" for="iapm-f-deviceid">Device</label><input class="form-control input-sm" id="iapm-f-deviceid" name="device_id" value="{{ request('device_id') }}" placeholder="Device ID">
        <label class="checkbox-inline"><input type="checkbox" name="escalation" value="pending" @checked(request('escalation')==='pending')> Awaiting escalation</label>
        <button class="btn btn-default btn-sm">Filter</button>
    </form>
    <span class="spacer"></span>
    @include('iapm::partials.auto-refresh')
</div>

@include('iapm::partials.result-count',['paginator'=>$incidents,'noun'=>'incident'])

@if($incidents->count())
{{-- Bulk form lives outside the table; checkboxes attach via the form= attribute so per-row action forms aren't nested. --}}
<form id="iapm-bulk-incidents" method="post" action="{{ route('iapm.incidents.bulk') }}" class="form-inline" data-iapm-busy data-iapm-confirm="Apply this operation to the selected incidents?">@csrf
    <label class="sr-only" for="iapm-bulk-incident-op">Bulk operation</label>
    <select name="operation" id="iapm-bulk-incident-op" class="form-control input-sm"><option value="acknowledge">Acknowledge</option><option value="mute">Mute</option><option value="unmute">Unmute</option></select>
    <label class="sr-only" for="iapm-bulk-incident-muted">Mute until</label>
    <input type="datetime-local" name="muted_until" id="iapm-bulk-incident-muted" class="form-control input-sm" title="Required when muting">
    <button class="btn btn-warning btn-sm" data-iapm-bulk-button="incidents" disabled>Apply to selected<span data-iapm-bulk-count></span></button>
</form>
<div class="iapm-table-wrap" style="margin-top:8px;" data-iapm-bulk-scope="incidents"><table class="table table-hover table-condensed iapm-sticky">
<thead><tr>
<th style="width:2em;"><input type="checkbox" aria-label="Select all incidents on this page" data-iapm-toggle-all=".iapm-bulk"></th>
@include('iapm::partials.sort-header',['column'=>'id','label'=>'ID','numeric'=>true])
<th>Interface</th><th>Policy</th>
@include('iapm::partials.sort-header',['column'=>'state','label'=>'State'])
@include('iapm::partials.sort-header',['column'=>'severity','label'=>'Severity'])
@include('iapm::partials.sort-header',['column'=>'first_seen_at','label'=>'Down'])
@include('iapm::partials.sort-header',['column'=>'last_seen_at','label'=>'Last seen'])
<th>Actions</th>
</tr></thead>
<tbody>@foreach($incidents as $i)@php($c=(array)$i->context_json)<tr>
<td><input class="iapm-bulk" type="checkbox" form="iapm-bulk-incidents" name="incident_ids[]" value="{{ $i->id }}" aria-label="Select incident {{ $i->id }}"></td>
<td><a href="{{ route('iapm.incidents.show',$i) }}">{{ $i->id }}</a></td>
<td class="iapm-truncate" title="{{ ($c['hostname'] ?? $i->device_id).' — '.($c['ifAlias'] ?? '') }}"><a href="{{ \LibreNMS\Plugins\InterfaceAlertPolicyManager\Support\LibreNmsRoutes::device($i->device_id) }}">{{ $c['hostname'] ?? $i->device_id }}</a> — {{ $c['ifName'] ?? $i->port_id }}</td>
<td>@if(! $i->policy)<span class="text-warning">none</span>
@elseif($iapmCanManagePolicies)<a href="{{ route('iapm.policies.edit',$i->policy) }}">{{ $i->policy->name }}</a>
@else{{ $i->policy->name }}@endif</td>
<td>@include('iapm::partials.state-label',['state'=>$i->state->value])@if($i->muted_until && $i->muted_until->isFuture()) <i class="fa fa-volume-off iapm-hint" title="Muted until {{ $i->muted_until }}"></i>@endif</td>
<td>{{ $i->severity->value }}</td>
<td>@include('iapm::partials.time',['at'=>$i->first_seen_at])</td>
<td>@include('iapm::partials.time',['at'=>$i->last_seen_at])</td>
<td class="iapm-actions" style="white-space:nowrap;">
    @if($i->state->value!=='acknowledged' && $i->state->value!=='recovered')<form method="post" action="{{ route('iapm.incidents.acknowledge',$i) }}">@csrf<button class="btn btn-default btn-xs" title="Acknowledge" aria-label="Acknowledge incident {{ $i->id }}"><i class="fa fa-check"></i></button></form>@endif
    @if(!($i->muted_until && $i->muted_until->isFuture()) && $i->state->value!=='recovered')<form method="post" action="{{ route('iapm.incidents.mute',$i) }}">@csrf<input type="hidden" name="muted_until" value="{{ now()->addHour()->format('Y-m-d\TH:i:s') }}"><button class="btn btn-default btn-xs" title="Mute 1 hour" aria-label="Mute incident {{ $i->id }} for one hour"><i class="fa fa-volume-off"></i></button></form>@elseif($i->muted_until && $i->muted_until->isFuture())<form method="post" action="{{ route('iapm.incidents.unmute',$i) }}">@csrf<button class="btn btn-default btn-xs" title="Unmute" aria-label="Unmute incident {{ $i->id }}"><i class="fa fa-volume-up"></i></button></form>@endif
    <form method="post" action="{{ route('iapm.incidents.reconcile',$i) }}" data-iapm-busy>@csrf<button class="btn btn-default btn-xs" title="Reconcile now" aria-label="Reconcile incident {{ $i->id }} now" data-busy="…"><i class="fa fa-refresh"></i></button></form>
</td>
</tr>@endforeach</tbody></table></div>{{ $incidents->links() }}
@else
@include('iapm::partials.empty-state',['title'=>'No incidents match','body'=>'No interface incidents recorded yet, or none match the current filter. Incidents appear once LibreNMS posts an alert to IAPM.','route'=>route('iapm.setup-helper'),'action'=>'Open setup helper'])
@endif
</div>@endsection
