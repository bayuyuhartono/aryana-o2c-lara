---
type: llm
focus: trace
weight: 1
---

Create/update business logic lives in Action class(es) under app/Domains/Invoice/Actions; the controller does not call Invoice::create or ->update directly
