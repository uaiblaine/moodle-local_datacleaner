# The caches are purged through the configuration of the deleted file (LD11).
my $from = q~                \core_cache\factory::reset();~;
my $to = q~                clearstatcache();~;
s/\Q$from\E/$to/s;
