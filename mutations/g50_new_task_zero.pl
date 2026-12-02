# A task of no steps divides by zero.
my $from = q~        $perc = $total > 0 ? $itemno * 100 / $total : 100;~;
my $to = q~        $perc = $itemno * 100 / $total;~;
s/\Q$from\E/$to/s;
