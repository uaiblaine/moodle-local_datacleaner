# The integrations' config is emptied to a string core cannot decode.
my $from = q~const EMPTY_CONFIG = '{}';~;
my $to = q~const EMPTY_CONFIG = '';~;
s/\Q$from\E/$to/s;
