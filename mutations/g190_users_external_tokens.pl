# The cleaned users keep their external_tokens rows.
my $from = q~        ['external_tokens', 'userid', null],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
