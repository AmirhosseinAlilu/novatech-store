# Search Query Privacy & PII Protection

This document outlines the privacy controls and data minimization rules protecting customer identity within the search logging subsystem.

## Threat Model & Privacy Risks

Customers occasionally paste personal identifiers into the storefront search bar:
- Mobile numbers (`+15551234567`, `5551234567`, or Unicode digits)
- National Identification Numbers (10 consecutive digits)
- Credit/Debit Card Numbers (16 digits or 4 groups of 4 digits)
- Bank Account IBANs (`IR...`)
- Email addresses (`customer@example.com`)
- PII-laden inquiries or long paragraphs

Without filtering, these queries would persist into:
1. `search_terms` (publicly exposed via `/api/v1/search/popular` autocomplete!)
2. `search_histories` (per-user history)
3. `search_term_daily` (daily analytics)

## Privacy Guard Implementation (`SearchQueryPrivacyFilter`)

The `SearchQueryPrivacyFilter::shouldLog(string $query): bool` guard is evaluated in `LogSearchTerm` before any database write occurs:

```
[Customer Query]
       |
       v
[SearchQueryPrivacyFilter]
       |
       +---> Contains >= 8 consecutive digits? -------------> REJECT (Skip Logging)
       +---> Contains '@' (email pattern)? ------------------> REJECT (Skip Logging)
       +---> Matches 16-digit bank card regex? --------------> REJECT (Skip Logging)
       +---> Matches IBAN format (IR + digits)? -------------> REJECT (Skip Logging)
       +---> Query length > 60 characters? ------------------> REJECT (Skip Logging)
       +---> Query word count > 8 words? --------------------> REJECT (Skip Logging)
       |
       v (Safe Query)
[Persist to search_terms & search_term_daily]
```

## Customer Search Experience Unaffected

When a query is rejected by the privacy filter:
- The customer still receives search results (e.g., if someone searched for a product SKU alongside a number).
- However, the query is **completely dropped** from the analytics tables and popular search suggestions.
- Zero customer identity leaks occur.
