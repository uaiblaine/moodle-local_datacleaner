# The prefix of the per-environment keys is an unescaped LIKE pattern.
my $from = q~$DB->sql_like_escape(self::ENV_KEY_PREFIX) . '%'~;
my $to = q~self::ENV_KEY_PREFIX . '%'~;
s/\Q$from\E/$to/s;
