# The list of content references is asked only when the name rule does not match (LE-1).
my $from = q~$content = self::is_content_reference(~;
my $to = q~$content = !$willuse && self::is_content_reference(~;
s/\Q$from\E/$to/s;
