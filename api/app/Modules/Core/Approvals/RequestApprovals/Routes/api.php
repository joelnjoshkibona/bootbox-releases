<?php

// Approvals are written only by the approval engine, through /requests/{uuid}/act and complete-step.
// The generated CRUD routes are removed: a raw create or edit would skip the routing and the one-approval-per-user rule.

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]
// [generator:region:hand-routes:start]
// [generator:region:hand-routes:end]
