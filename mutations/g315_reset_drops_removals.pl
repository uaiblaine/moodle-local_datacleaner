# reset() forgets the removal statements, so revert() leaves the foreign keys in place.
my $from = q~    public static function reset(): void {
~;
my $to = q~    public static function reset(): void {
        self::$constraintremovalqueries = [];
~;
s/\Q$from\E/$to/s;
