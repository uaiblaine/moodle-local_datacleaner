# The secret of an LTI tool proxy stays.
my $from = q~        ['lti_tool_proxies', 'secret', null, []],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
