# A MySQL executable comment is dropped as a comment.
my $from = q~if ($mysql && $executable) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
