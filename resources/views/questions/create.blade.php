@extends('edu::layouts.app')

@section('content')
<div class="{{ $isMobileR ? 'mbcontent' : 'content' }}">

    <h2>{{ __('Add Question') }} - Group {{ $groupId }} - Unit {{ $unitName ?? $unitId }}</h2>

    <form method="POST" action="{{ route('edu.questions.store') }}">
        @csrf

        <input type="hidden" name="groupid" value="{{ $groupId }}">
        <input type="hidden" name="unitid" value="{{ $unitId }}">
        <input type="hidden" name="auto" value="{{ $auto }}">

        <b>{{ __('Question Type') }}</b><br>
        <select name="qtype" class="form-control">
            @foreach($questionTypes as $type)
                <option value="{{ $type->questionType }}">{{ $type->questionName }}</option>
            @endforeach
        </select><br>

        <b>{{ __('Knowledge Point') }}</b><br>
        <select name="qknowledge" class="form-control">
            @foreach($knowledgeList as $k)
                <option value="{{ $k->knowledgeID }}">{{ $k->knowledgeName }}</option>
            @endforeach
        </select><br>

        <b>{{ __('Exam Type') }}</b><br>
        <select name="examtype" class="form-control">
            @foreach($examTypes as $e)
                <option value="{{ $e->examType }}">{{ $e->examName }}</option>
            @endforeach
        </select><br>

        <b>{{ __('Question Title') }}</b><br>
        <textarea name="title" rows="5" class="form-control">{{ old('title') }}</textarea><br>

        <b>{{ __('Answer') }}</b><br>
        @if($auto == 1)
            <input type="text" name="answer" class="form-control"><br>
        @else
            <textarea name="answer" rows="5" class="form-control"></textarea><br>
        @endif

        <button type="submit" class="btn btn-primary">{{ __('Submit') }}</button>
        <a href="{{ route('edu.exams.showUnit', ['groupid' => $groupId, 'unitid' => $unitId]) }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
    </form>

</div>
@endsection
