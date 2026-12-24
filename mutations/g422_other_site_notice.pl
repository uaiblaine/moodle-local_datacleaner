# The management page does not name the recorded site (LD12).
my $from = q~if ($otherwwwroot !== null) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
