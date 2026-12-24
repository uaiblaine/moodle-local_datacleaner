# The listed content references are not followed (LD2).
my $from = q~        if (in_array($fieldname, self::CONTENT_REFERENCES[$parent][$tablename] ?? [], true)) {~;
my $to = q~        if (false) {~;
s/\Q$from\E/$to/s;
