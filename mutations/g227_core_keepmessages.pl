# keepmessages is ignored.
my $from = q~        if ($keepmessages) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
