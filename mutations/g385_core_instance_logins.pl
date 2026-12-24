# The WebDAV login stays (LD3).
my $from = q~in_array($name, self::LOGIN_NAMES, true)~;
my $to = q~false~;
s/\Q$from\E/$to/s;
