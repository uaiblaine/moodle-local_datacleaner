# The feed a block names without a list is not seen.
my $from = q~(array) ($config->rssid ?? [])~;
my $to = q~array_filter([$config->rssid ?? []], 'is_array')[0] ?? []~;
s/\Q$from\E/$to/s;
