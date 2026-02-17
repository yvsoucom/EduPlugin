@extends('edu::layouts.app')

@section('content')
<div class="{{ $isMobileR ? 'mbcontent' : 'content' }}">

    <h2>{{ __('Unit Details') }} - {{ $unitName ?? $unitId }}</h2>

    <b>{{ __('Unit ID') }}:</b> {{ $unitId }}<br>
    <b>{{ __('Unit Name') }}:</b> {{ $unitName ?? 'N/A' }}<br>

    <b>{{ __('Exam Type') }}</b><br>
    <select class="form-control">
        @foreach($examTypes as $e)
            <option value="{{ $e->examType }}">{{ $e->examName }}</option>
        @endforeach
    </select><br>

    <b>{{ __('Knowledge Points') }}</b><br>
    <select class="form-control">
        @foreach($knowledgeList as $k)
            <option value="{{ $k->knowledgeID }}">{{ $k->knowledgeName }}</option>
        @endforeach
    </select><br>

    <a href="{{ route('edu.questions.create', ['groupid' => $groupId, 'unitid' => $unitId]) }}" class="btn btn-success">{{ __('Add Question') }}</a>

</div>
@endsection
