# The MySQL delete takes rows whose reference is NULL.
my $from = q~                     WHERE p.id IS NULL AND c.{$field} <> 0";~;
my $to = q~                     WHERE p.id IS NULL";~;
s/\Q$from\E/$to/s;
