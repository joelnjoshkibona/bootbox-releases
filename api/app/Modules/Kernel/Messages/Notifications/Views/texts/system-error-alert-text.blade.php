[{!! $data['error_environment'] ?? '' !!}] {!! $data['app_name'] ?? '' !!} — System Error

{!! $data['error_class'] ?? '' !!}: {!! $data['error_message'] ?? '' !!}

Location:    {!! $data['error_file'] ?? '' !!}:{!! $data['error_line'] ?? '' !!}
Request:     {!! $data['error_method'] ?? '' !!} {!! $data['error_url'] ?? '' !!}
User:        #{!! $data['error_user_id'] ?? '' !!} ({!! $data['error_ip'] ?? '' !!})
User-Agent:  {!! $data['error_user_agent'] ?? '' !!}
Request ID:  {!! $data['error_request_id'] ?? '' !!}
Code:        {!! $data['error_code'] ?? '' !!}
Time:        {!! $data['error_time'] ?? '' !!}

--- Stack Trace ---
{!! $data['error_stack'] ?? '' !!}

--- Request Headers ---
{!! $data['error_headers'] ?? '' !!}

--- Query String ---
{!! $data['error_query'] ?? '' !!}

--- Request Body ---
{!! $data['error_body'] ?? '' !!}

--- Previous Exceptions ---
{!! $data['error_previous'] ?? '' !!}
