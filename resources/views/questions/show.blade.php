@extends('edu::layouts.app')

@section('content')
<div class="{{ $isMobileR ? 'mbcontent' : 'content' }}">

    <h2>{{ __('Question Details') }} - Group {{ $question->domainID }}</h2>

    <b>{{ __('Question Type') }}:</b> {{ $question->questionTypeName ?? 'N/A' }}<br>
    <b>{{ __('Unit') }}:</b> {{ $unitName ?? 'N/A' }}<br>
    <b>{{ __('Knowledge Point') }}:</b> {{ $knowledgeName ?? 'N/A' }}<br>
    <b>{{ __('Exam Type') }}:</b> {{ $examName ?? 'N/A' }}<br>
    <b>{{ __('Status') }}:</b> {{ $question->status }}<br>

    <form method="POST" action="{{ route('edu.questions.update', ['questionId' => $question->questionid]) }}">
        @csrf
        @method('PUT')

        <b>{{ __('Question Title') }}</b><br>
        <textarea name="title" rows="5" class="form-control">{{ old('title', $question->question) }}</textarea><br>

        @foreach($subQuestions as $index => $sub)
            <b>{{ __('Subquestion') }} {{ $index + 1 }}</b><br>
            <textarea name="subquestions[{{ $index }}][subtitle]" rows="3" class="form-control">{{ old("subquestions.$index.subtitle", $sub->subquestion) }}</textarea><br>

            <b>{{ __('Subquestion Answer') }}</b><br>
            @if($auto == 1)
                <input type="text" name="subquestions[{{ $index }}][answer]" value="{{ old("subquestions.$index.answer", $sub->subAnswer) }}" class="form-control"><br>
            @else
                <textarea name="subquestions[{{ $index }}][answer]" rows="3" class="form-control">{{ old("subquestions.$index.answer", $sub->subAnswer) }}</textarea><br>
            @endif
        @endforeach

        <button type="submit" class="btn btn-primary">{{ __('Submit') }}</button>
        <a href="{{ route('edu.questions.index', ['groupid' => $question->domainID, 'status' => $question->status]) }}" class="btn btn-secondary">{{ __('Cancel') }}</a>
    </form>

    <form method="POST" action="{{ route('edu.questions.destroy', ['questionId' => $question->questionid]) }}" style="margin-top:10px;">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-danger">{{ __('Delete') }}</button>
    </form>
</div>
@endsection
