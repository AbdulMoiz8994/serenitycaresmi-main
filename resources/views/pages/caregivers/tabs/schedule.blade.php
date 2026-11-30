@can('create', \App\Models\Schedule::class)
    @php($cgScheduleCreateUrl = route('schedule.create', ['employee_id' => $caregiver->id]))
@else
    @php($cgScheduleCreateUrl = null)
@endcan

<x-schedule.ledger
    :schedules="$caregiver->schedules"
    context="caregiver"
    :createUrl="$cgScheduleCreateUrl"
    :personName="$caregiver->first_name" />
