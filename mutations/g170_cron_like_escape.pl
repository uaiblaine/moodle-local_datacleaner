# The cron lock prefix is an unescaped LIKE pattern.
my $from = q~$prefix = $DB->sql_like_escape('cron_') . '%';~;
my $to = q~$prefix = 'cron_%';~;
s/\Q$from\E/$to/s;
