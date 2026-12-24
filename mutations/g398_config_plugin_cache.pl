# A deleted plugin setting stays in core's cache (LD5).
my $from = q~                \cache_helper::invalidate_by_definition('core', 'config', [], array_values($plugins));
~;
my $to = q~~;
s/\Q$from\E/$to/s;
