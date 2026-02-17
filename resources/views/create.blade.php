@extends('edu::layouts.edu')

@section('content')
<form method="POST" action="{{ route('edu.questions.store', $groupId) }}">
    @csrf
    <label>Question:</label>
    <textarea name="title" class="ckeditor"></textarea>

    <label>Answer:</label>
    <textarea name="answer" class="ckeditor"></textarea>

    <label>Unit:</label>
    <select name="unit_id"></select>

    <label>Question Type:</label>
    <select name="question_type"></select>

    <label>Exam Type:</label>
    <select name="exam_type"></select>

    <button type="submit">Submit</button>
</form>

<script src="https://cdn.ckeditor.com/4.20.0/standard/ckeditor.js"></script>
<script>
    CKEDITOR.replaceAll('ckeditor');
</script>
@endsection
