@extends('templates.citizen')

@section('content')

<main class="citizen-calendar-page">

    <header class="citizen-calendar-heading">
        <h1>Health Center Event Calendar</h1>

        <p>
            Check out upcoming community health programs, checkups, and schedules.
        </p>
    </header>

    <div id="calendar"></div>

</main>

<script nonce="{{ request()->attributes->get('csp_nonce') }}" src="{{ asset('vendor/fullcalendar.min.js') }}" integrity="sha384-B1OFx8Gy9GjPu8UbUyXbGQpzll9ubAUQ9agInFJ8NnD7nYG1u/CLR+Sqr5yifl4q" crossorigin="anonymous"></script>

<script nonce="{{ request()->attributes->get('csp_nonce') }}">
document.addEventListener('DOMContentLoaded', function() {

    var calendarEl = document.getElementById('calendar');

    var calendar = new FullCalendar.Calendar(calendarEl, {

        initialView: 'dayGridMonth',

        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,listWeek'
        },

        // Pulls event data from the existing public events route
        events: '{{ route('publicevents') }}',

        eventClick: function(info) {

            const details = [
                'Event: ' + info.event.title,
                'Time: ' + (info.event.extendedProps.time || 'All Day'),
                'Description: ' + (info.event.extendedProps.description || 'No description provided.')
            ].join('\n');
            window.alert(details);

        }

    });

    calendar.render();

});
</script>

@endsection