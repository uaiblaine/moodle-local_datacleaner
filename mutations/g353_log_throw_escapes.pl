# A reading that throws ends the wash instead of hiding the statement.
my $from = q~        } catch (\Throwable $e) {
            return self::LOG_HIDDEN;
        }
        return $copy;~;
my $to = q~        } finally {
            $copy .= '';
        }
        return $copy;~;
s/\Q$from\E/$to/s;
