# A saved setting outside the admin tree is listed again among the search results.
my $from = q~            $record->display = !isset($configitems[$record->plugin][$record->name]);~;
my $to = q~            $record->display = true;~;
s/\Q$from\E/$to/s;
