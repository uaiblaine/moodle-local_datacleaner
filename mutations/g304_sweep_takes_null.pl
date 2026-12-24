# The portable sweep deletes rows whose reference is NULL.
my $from = q~        $keep = $keepnull ? " AND {{$child}}.{$field} <> 0" : '';~;
my $to = q~        $keep = '';~;
s/\Q$from\E/$to/s;
