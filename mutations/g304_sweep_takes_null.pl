# The portable delete takes rows whose reference is NULL.
my $from = q~                  AND {{$child}}.{$field} <> 0";~;
my $to = q~";~;
s/\Q$from\E/$to/s;
