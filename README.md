<h1>Real-Time On Duty Management System</h1>
We had Developed an Real time On Duty Management System which tracks the On Duty System in our College

<h1>Why We Developed this System?</h1>

→ To Reduce the Amout of Papers Usage by Making it Digitalized System

→ It manages the System without any Human errors 

<h2>Features Added</h2>

- RBAC - Role-Based Access Control
- Encrypting Password for Every User Using Advance Encrypting Algorithm
- Notifying the Tracking of Every Request Through Mail Transferring
- Exporting the OD Request Report Monthly Wise as CSV
- Every User (Or) Roles Data can be Edited through Admin Dashboard

<h2>Tech stack Used</h2>

| Layer | **Technology** |
| --- | --- |
| Frontend | HTML, CSS, JS |
| Backend | PHP |
| Database | MySQL |
| Mail Transfer | PHPMailer |

<h2>Project Architectural Diagram</h2>

<img width="770" height="486" alt="image" src="https://github.com/user-attachments/assets/1c1313fa-78f9-48a1-85a7-39ebe1dee6ee" />


<h2>Workflow</h2>

```
┌─────────────────────────────────────────────────────────────────┐
│                    LOGIN - RBAC SYSTEM                          │
│  Roles: Student | Mentor | CA | HOD | Principal | Lab Tech |   │
│         JA                                                       │
└─────────────────────────────────────────────────────────────────┘
                              ↓
                    ┌─────────────────┐
                    │    STUDENT      │
                    │  Creates New    │
                    │  OD Request     │
                    └─────────────────┘
                              ↓
                    ┌─────────────────┐
                    │  Email to       │
                    │  MENTOR         │
                    └─────────────────┘
                              ↓
                    ┌─────────────────┐
                    │   MENTOR        │
                    │  Accept/Reject  │
                    └─────────────────┘
                              ↓
                    ┌─────────────────┐
                    │  Email to HOD   │
                    └─────────────────┘
                              ↓
                    ┌─────────────────┐
                    │      HOD        │
                    │  Accept/Reject  │
                    └─────────────────┘
                              ↓
                ┌─────────────┴─────────────┐
                │                           │
         [Type: INTERNAL]            [Type: EXTERNAL]
         [Lab Required]                     │
                │                           ↓
                ↓                  ┌─────────────────┐
    ┌──────────────────┐           │   PRINCIPAL     │
    │  LAB TECHNICIAN  │           │  Approval       │
    │  Check Capacity  │           └─────────────────┘
    └──────────────────┘                   │
                │                          │
        ┌───────┴────────┐                 │
        │                │                 │
    [Lab Full]      [Lab Available]        │
        │                │                 │
        ↓                ↓                 ↓
  ┌──────────┐    ┌──────────┐      ┌──────────┐
  │ Redirect │    │  Assign  │      │  Update  │
  │ to Alt   │    │  to Lab  │      │ Dashboard│
  │   Lab    │    │          │      │          │
  └──────────┘    └──────────┘      └──────────┘
        │                │                 │
        └────────┬───────┘                 │
                 │                         │
                 ↓                         │
         ┌───────────────┐                 │
         │  Update CA &  │◄───────────────┘
         │  JA Dashboard │
         │ (View Only)   │
         └───────────────┘

```

**Legend:**

- **CA** = Class Advisor (View privilege only)
- **JA** = Junior Admin (View privilege only)
- **Internal OD** = Goes through Lab Technician if lab required
- **External OD** = Goes to Principal, bypasses Lab Technician
<h2>Project File Image</h2>
<img width="1170" height="587" alt="image" src="https://github.com/user-attachments/assets/5e4c4745-07ad-44f8-8944-88c31a43c03a" />
<img width="1166" height="574" alt="image" src="https://github.com/user-attachments/assets/76ea43d7-e9cf-4f55-9c68-9f877e3efa93" />

<h2>Contributors</h2>
<ul>
  <li>David W Joshua <a href="https://github.com/DavidWJoshua">Github</a></li>
  <li>Lalith Krishnan  <a href="https://github.com/lalkrish2006">Github</a></li>
  <li>Rishikesh <a href="https://github.com/dynamo-pentester">Github</a></li>
</ul>
