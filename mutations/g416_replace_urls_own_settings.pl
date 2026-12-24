# The cleaner rewrites its own original URL (LD9).
my $from = q~        ['config_plugins', 'cleaner_replace_urls', 'origsiteurl'],
~;
my $to = q~~;
s/\Q$from\E/$to/s;
