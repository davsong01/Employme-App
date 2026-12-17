@extends('dashboard.admin.index')
@section('title', 'Edit email content')
@section('content')
<div class="container-fluid"><div class="card"><div class="card-body">
    <h4 class="card-title">Edit email content</h4>
    <p>Recipient: {{ $emailLog->recipient }}</p>
    <p class="text-muted">Changes apply to this saved email for future resends. Save your changes, then use Resend in Email Logs.</p>
    <form method="POST" action="{{ route('admin.email-logs.update', $emailLog) }}">
        @csrf
        @method('PATCH')
        <div class="mb-3">
            <label for="email-subject">Subject</label>
            <input id="email-subject" name="subject" class="form-control" value="{{ old('subject', $emailLog->subject) }}" maxlength="255" required>
            @error('subject')<small class="text-danger">{{ $message }}</small>@enderror
        </div>
        <div class="mb-3">
            <label for="email-content">Email content</label>
            <textarea id="email-content" name="content" class="form-control" rows="20">{{ old('content', $emailLog->content) }}</textarea>
            @error('content')<small class="text-danger">{{ $message }}</small>@enderror
        </div>
        <button class="btn btn-primary" type="submit">Save content</button>
        <a class="btn btn-outline-secondary" href="{{ route('admin.email-logs.index') }}">Back to Email Logs</a>
    </form>
</div></div></div>
@endsection

@section('extra-scripts')
<script>
    CKEDITOR.replace('email-content', {
        height: 420,
        removePlugins: 'sourcearea',
        toolbar: [
            {name: 'basicstyles', items: ['Bold', 'Italic', 'Underline', 'RemoveFormat']},
            {name: 'paragraph', items: ['NumberedList', 'BulletedList', 'Outdent', 'Indent', 'Blockquote']},
            {name: 'links', items: ['Link', 'Unlink']},
            {name: 'styles', items: ['Format', 'FontSize']},
            {name: 'colors', items: ['TextColor', 'BGColor']},
            {name: 'clipboard', items: ['Undo', 'Redo']}
        ]
    });
</script>
@endsection
