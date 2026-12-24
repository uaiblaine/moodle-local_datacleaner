# A field declared as a key to another table is taken for a reference by its name (LD1).
my $from = q~        return $declared && !in_array($parent, $declared, true);~;
my $to = q~        return false;~;
s/\Q$from\E/$to/s;
