# The rows of kept users go too.
my $from = q~        $select = "{$usercolumn} {$insql}";~;
my $to = q~        $select = "({$usercolumn} {$insql} OR {$usercolumn} > 0)";~;
s/\Q$from\E/$to/s;
