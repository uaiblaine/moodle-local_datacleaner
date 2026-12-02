# The cleaned users keep their rest_api_tokens rows.
my $from = q~        ['rest_api_tokens', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
