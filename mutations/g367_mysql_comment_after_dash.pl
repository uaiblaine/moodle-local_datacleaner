# After a dash on MySQL the block comment is replaced by a space, which turns `1--/**/ 2` into a comment.
my $from = q~            } else if ($kind === self::SQL_BLOCK_COMMENT && $dbfamily === 'mysql' && str_ends_with($current, '-')) {~;
my $to = q~            } else if ($kind === self::SQL_BLOCK_COMMENT && $dbfamily === 'mysql' && false) {~;
s/\Q$from\E/$to/s;
