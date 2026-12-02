# A MySQL executable comment is dropped as a comment.
my $from = q~if ($mysql && preg_match('/\G\/\*M?!/', $sql, $unused, 0, $i)) {~;
my $to = q~if (false) {~;
s/\Q$from\E/$to/s;
