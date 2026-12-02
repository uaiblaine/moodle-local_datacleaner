# No stored production URL passes.
my $from = q~            if ($stored === null) {
                $reasons['error:nooriginalwwwroot']~;
my $to = q~            if (false) {
                $reasons['error:nooriginalwwwroot']~;
s/\Q$from\E/$to/s;
