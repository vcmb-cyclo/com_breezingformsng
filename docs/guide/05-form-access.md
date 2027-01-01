# Form access and spam controls

[Français](05-form-access.fr.md)

## Restrict one form in a public category

Open the form in **General**. Set **Access** to **Registered** to exclude guests, save, then check the form while signed out. Other forms keep their settings. Visitors must meet the viewing levels of the form and all its categories. Unpublish the form to close it to everyone on the site.

## Choose where the form can open

Set **Direct access to form** in the category options or in the form’s **General** tab.

| Choice | Result |
| --- | --- |
| Inherited | Use the nearest explicit category mode. If none is set, direct access is allowed. |
| Menu only | Require an accessible BreezingForms menu item for this form. |
| Integration only | Also accept a module, article plugin or ContentBuilder integration for this form. |
| Direct access allowed | Accept a standalone URL, subject to publication and viewing levels. |

An explicit form mode overrides the category mode. Hiding a link leaves its URL usable. **Menu only** still accepts a copied URL for an authorised menu item. Restrict **Access** if the audience itself must change.

## Manage permissions

A component administrator can expand **Permissions**, search for a group and check the calculated result. Upload and Payment control form actions. View, Export and Delete responses concern stored answers. Exporting and deleting also require permission to view the answers. Review ContentBuilder view permissions separately.

When transferring forms, check that the destination has matching groups, viewing levels and restricted categories. Resolve any missing matches reported during import before trying again.

## Reduce automated submissions

Under **Advanced**, enable the honeypot to reject submissions that fill a hidden field. A bot that leaves it empty can still submit. Set a minimum completion time and an hourly limit as needed. Zero disables the corresponding limit. The hourly limit applies per form and session, and also per IP address for guests. People sharing a connection may share that allowance.

Leave **Honeypot - Custom reply** blank to keep the warning, or enter a short plain-text reply such as “Message sent.” Only submissions that fill the honeypot receive this reply. No record is saved and no email is sent. If autofill triggers the honeypot, a visitor could mistakenly believe their message was delivered.

For a low-volume form receiving one automated submission per minute, try 10 per hour on a test site. Check legitimate repeat submissions before deployment. **Anti-spam** beside **Audit** in **Maintenance** shows blocked attempts over the last 24 hours, 7 days and 30 days. These overlapping totals include repeat attempts. After an upgrade, longer periods only include available history.
