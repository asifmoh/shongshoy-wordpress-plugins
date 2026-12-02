# Release verification scope

The release report accompanying the package records the measured local results and integration limitations.

The 1.2.0 upgrade fixture loads exported redirect records and synthetic later records into the original schema, then compares every original field after the 1.3.0 upgrade. Redirect, import, rendering, storage and browser checks use the isolated WordPress instance. Production settings, private input exports and test fixtures are excluded from the package.
