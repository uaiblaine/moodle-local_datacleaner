# The completion skip list is previewed with a LIKE.
my $from = q~    $where = 'c.shortname ' . $insql;~;
my $to = q~    $where = $DB->sql_like('c.shortname', ':sn0', false);
    $params = ['sn0' => reset($shortnames)];~;
s/\Q$from\E/$to/s;
