# The suffix matches anywhere in the address.
my $from = q~        $params = ['suffix' => $suffix, 'suffixmatch' => '%' . $DB->sql_like_escape($suffix)];~;
my $to = q~        $params = ['suffix' => $suffix, 'suffixmatch' => '%' . $DB->sql_like_escape($suffix) . '%'];~;
s/\Q$from\E/$to/s;
