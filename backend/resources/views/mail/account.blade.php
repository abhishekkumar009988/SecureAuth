<h1>SecureAuth</h1>
<p>{{ $subject }}</p>
@if($code)<p>Your code is <strong>{{ $code }}</strong>. It is valid for 5 minutes from your request.</p>@endif
@if($url)<p><a href="{{ $url }}">{{ $subject }}</a>. This link is valid for 15 minutes from your request.</p>@endif
<p>If you didn't request this, review your account activity.</p>
