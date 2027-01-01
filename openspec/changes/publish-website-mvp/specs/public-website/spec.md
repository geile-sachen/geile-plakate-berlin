# Spec Delta

## Purpose

Shows published posters to visitors, for scrolling and discovering, in German and English.

## ADDED Requirements

### Requirement: Stream of posters
The start page SHALL show the published posters as a grid, most recently published first. Each entry SHALL show, below its image, its title and Kiez ("title / Kiez", the title alone while the Kiez is unknown) and link to its page. A series SHALL be one entry, marked by an icon on its image that names the number of motifs for screen readers.

#### Scenario: New poster
- **WHEN** a poster is published
- **THEN** it is the first one in the stream

#### Scenario: More than one page
- **WHEN** there are more posters than fit on one page of the view (24 in the grid, 10 in the feed, 100 in the list)
- **THEN** a link leads to the older posters in the same view, and the footer stays reachable

#### Scenario: Nothing published
- **WHEN** no poster is public
- **THEN** the page says so instead of appearing broken

### Requirement: Three ways to view the stream
A menu SHALL offer three views of the published posters: the grid (two columns on phones, three on larger screens), the feed of large images one below the other, and a list of padded numbers and titles, the number small on the baseline of the large title, without a dash. Each view SHALL have its own address, work without JavaScript and mark itself as the current one in the menu. Without a chosen view, phones SHALL show the feed and larger screens the grid. Every image and line SHALL lead to the poster's page.

#### Scenario: Switch to the list
- **WHEN** a visitor picks "Liste" in the menu
- **THEN** they see one line per stream entry with its padded number and title, linked to its page

#### Scenario: Start page without a chosen view
- **WHEN** a visitor opens the start page on a phone and on a computer
- **THEN** the phone shows one poster below the other and the computer shows three columns

#### Scenario: Grid on a phone
- **WHEN** a visitor picks "Grid" on a phone
- **THEN** the posters stand in two columns and the browser loads the small image size

#### Scenario: Unknown view
- **WHEN** a visitor opens the start page with a view the site does not know
- **THEN** they see the start page as without a chosen view

### Requirement: Frame of every public page
Every public page SHALL show the name at the top, a row of buttons with Posters, About, both languages and the view menu, in this order, that stays at the top while the page scrolls, and at the very end the imprint and privacy links, one above the other on the right, and on the left a link to the Pixelfed profile once an account is connected, which stays in sight while the page scrolls. A headline or subheading of a text SHALL stand in capitals in the regular weight. The current choice in the view menu SHALL be bold, never underlined. The large space under the buttons SHALL be kept on the stream and the lists only. Every page SHALL come complete from the server and work without JavaScript; light or dark SHALL follow the device unless the visitor chooses one in the view menu; the choice SHALL be kept for the browser tab only (session storage), and nothing else SHALL be stored in the browser. Posters SHALL be dark on the stream, the lists and the poster pages, About on the About page. The view menu SHALL show the icon of the current view, and SHALL be left out on the About page.

#### Scenario: Where the visitor is
- **WHEN** a visitor opens the start page, then About
- **THEN** Posters is dark on the start page and About is dark on the About page, which has no view menu

#### Scenario: Choose dark
- **WHEN** a visitor picks "Dunkel" in the view menu and then opens another page in the same tab
- **THEN** that page is dark too
- **AND** picking "System" follows the device again and stores nothing

#### Scenario: Without JavaScript
- **WHEN** a visitor's browser runs no JavaScript
- **THEN** the menu, the views, the poster pages, the slideshow and the text pages still work

### Requirement: Poster page
Each published poster SHALL have a page headed "title / Kiez" with its image, title, client, designers, "Kiez, Ortsteil", the month photographed (never the day) and visible tags as outlined pills below their label, number and title on lines of their own, nothing wider than the poster, a link back to the overview, plus links to the next newer and older poster.

#### Scenario: Series
- **WHEN** a visitor opens a motif of a series
- **THEN** arrows on the poster lead to the previous and next motif and a stepper below it shows which motif of how many it is, each motif at its own address (`/de/12/2`)

#### Scenario: Facts missing
- **WHEN** place, photo date or tags are unknown
- **THEN** those lines are left out

#### Scenario: No title
- **WHEN** a poster has no title
- **THEN** it is called "Ohne Titel" in German and "Untitled" in English

#### Scenario: Only the upload date is known
- **WHEN** the date comes from the upload and not from the photo or the owner
- **THEN** no date is shown

### Requirement: Tips about an unknown designer
The page of a poster without a credited designer SHALL say "Unbekannt" / "Unknown" for the designer and SHALL offer a button to name them. An unknown client is shown the same way, without a button. The link SHALL open an email to the contact address from the settings, with the number and address of the poster filled in. The address SHALL come from the site address in the configuration, never from the request; without a configured site address the email names the path of the poster only. A tip SHALL NOT change the poster; the owner checks it and enters the credit. Without a contact address, the link SHALL be left out.

#### Scenario: Designer unknown
- **WHEN** a visitor opens the page of poster 12, which has no designer
- **THEN** it says that the designer is unknown, and a link opens an email that names poster 12 and its address

#### Scenario: Designer known
- **WHEN** a poster has at least one designer
- **THEN** the designers are shown and no such link

#### Scenario: Series with one unknown designer
- **WHEN** a visitor moves from a motif with a designer to one without
- **THEN** the link appears for that motif and names its number

#### Scenario: No contact address
- **WHEN** the owner has not entered a contact address
- **THEN** the page says that the designer is unknown and shows no link

#### Scenario: Request for another host name
- **WHEN** a request for the page of poster 12 names a host other than the site's own
- **THEN** the email in the link still names the site's own address of poster 12

### Requirement: Lists by tag and place
Every visible tag, Kiez and Ortsteil on a poster page SHALL link to a list of all published posters that share it, shown like the stream with the number of posters.

#### Scenario: Browse by tag
- **WHEN** a visitor follows a tag
- **THEN** only published posters with that confirmed tag are listed, newest publication first

#### Scenario: Browse by Ortsteil
- **WHEN** a visitor follows an Ortsteil
- **THEN** published posters from all its Kieze are listed

#### Scenario: Merged tag
- **WHEN** a visitor opens the list of a tag that was merged into another after the beta began
- **THEN** they are sent permanently to the list of the other tag

#### Scenario: Retired tag
- **WHEN** a visitor opens the list of a tag that was retired after the beta began
- **THEN** the page answers "gone"

#### Scenario: Empty or hidden list
- **WHEN** no published poster has the tag or place, or the tag is not visible to visitors
- **THEN** the page answers "not found"

### Requirement: Owner chooses visible tag groups
The owner SHALL be able to switch each tag family on or off for visitors. Hidden families SHALL stay available in the private area. Occasion, typography (Schriftart) and imagery SHALL be visible at the start. Retired tags SHALL NOT be shown.

#### Scenario: Hide a group
- **WHEN** the owner hides a family
- **THEN** its tags disappear from all public pages and stay on the posters

### Requirement: Addresses that stay
Public addresses SHALL follow the address table in the design, with German words in German addresses and English words in English ones. The address of a poster or a series SHALL consist of language and number only, and the address of a motif in a series SHALL add its motif number. Once the beta has begun, an address SHALL keep leading to the same content, also after the launch design.

#### Scenario: Title corrected during the beta
- **WHEN** the owner changes the title of poster 12
- **THEN** `/en/12` still shows it

#### Scenario: District in both languages
- **WHEN** a visitor on `/de/stadtteil/neukoelln` switches to English
- **THEN** they see `/en/district/neukoelln`

#### Scenario: More than one spelling
- **WHEN** a visitor opens a poster or list address with a trailing slash or capital letters
- **THEN** they are sent permanently to the one correct spelling

#### Scenario: Motif number on a single poster
- **WHEN** a visitor opens `/en/12/1` and entry 12 is a single poster
- **THEN** they are sent to `/en/12`

### Requirement: German and English
Every public page SHALL exist at a German and an English address with a link to the same page in the other language. Texts, tag names and dates SHALL follow the language, with US spelling and US dates in English; the poster's own title SHALL stay as printed.

#### Scenario: Switch language
- **WHEN** a visitor on the German page of poster 12 switches to English
- **THEN** they see the English page of poster 12

#### Scenario: First visit
- **WHEN** a visitor opens the bare address
- **THEN** they are sent to German or English according to their browser, with English for other languages

### Requirement: Private data stays private
Public pages, images and their addresses SHALL NOT reveal exact positions, original files, image metadata, unpublished posters, unconfirmed suggestions, the AI's texts and observations or which AI model was used. Only the title, image description and sentence in the version the owner approved are shown. An answer that differs for the signed-in owner SHALL only be kept by the owner's own browser, and no public answer SHALL set or renew a cookie.

#### Scenario: Image download
- **WHEN** a visitor saves a poster image, and the copy it was made from carried GPS, a comment and XMP data
- **THEN** the file contains no GPS or other metadata

#### Scenario: Nothing private on any public page
- **WHEN** a poster with GPS, poster text, venue, dates, AI observations, an AI image description, an unconfirmed tag and a tag of a hidden group is published, and a visitor opens every public address (stream, poster page, not-found page, drafts and their data)
- **THEN** none of these, no storage key of the original, large copy or thumbnail, and not the AI model's name appear

#### Scenario: Private copies
- **WHEN** a visitor asks for the original, the large copy or the thumbnail of a published poster, under any address
- **THEN** the answer is "not found" or the sign-in page

#### Scenario: Owner looks at the site
- **WHEN** the signed-in owner, whose session was last renewed an hour ago, opens public pages and images, including the image of a poster taken down
- **THEN** no answer sets a cookie, and every image answer may be kept by the owner's browser only

#### Scenario: Unpublished poster
- **WHEN** a visitor requests the image or page of an unpublished poster
- **THEN** the page answers "not found"

### Requirement: Fast and accessible pages
Public pages SHALL work without JavaScript, on phones and computers, and by keyboard. Images SHALL be delivered in sizes that suit the screen, reserve their space while loading, and carry the approved image description.

#### Scenario: Phone
- **WHEN** a visitor opens the stream on a phone
- **THEN** the browser loads a smaller image than on a large screen and the page does not jump while loading

### Requirement: No tracking
Public pages SHALL load nothing from other servers, SHALL set no cookies for visitors, SHALL store nothing in the browser and SHALL use no analytics. Every public page SHALL send the security headers of ADR-0012.

#### Scenario: First visit
- **WHEN** a new visitor opens any public page
- **THEN** no cookie is set and every request goes to the site itself

#### Scenario: Security headers
- **WHEN** a visitor opens any public page
- **THEN** the answer allows content from the site itself only, forbids being shown in a frame and forbids guessing file types

#### Scenario: Nothing stored in the browser
- **WHEN** the scripts of the public pages run
- **THEN** they use no cookies, local storage or other lasting storage, and session storage only for the chosen light or dark

### Requirement: Link previews
Poster pages SHALL provide title, image and description for previews in messengers and social networks.

#### Scenario: Shared link
- **WHEN** a poster link is pasted into a service that shows previews
- **THEN** the preview shows the poster image and title

### Requirement: About page
The site SHALL have an About page in both languages that says what the site is, how posters are chosen, that showing a poster is not an endorsement of its message, and that misanthropic content is left out. It SHALL name the project that inspired the site, with a link. The owner SHALL edit the text in the private area. Wherever a text of the settings says `{email}`, the pages SHALL show the contact address; saving the settings SHALL put `{email}` where that address was written out.

#### Scenario: Read about the site
- **WHEN** a visitor on `/de/ueber` switches to English
- **THEN** they see the English text at `/en/about`

#### Scenario: Contact address changes
- **WHEN** the owner changes the contact address in the settings
- **THEN** About, imprint and privacy show the new address wherever they showed the old one

#### Scenario: Text missing
- **WHEN** the About text in the settings is empty in one language
- **THEN** the page shows the approved standard text in that language

### Requirement: Title card
On arrival from outside the public pages, the first page of the grid SHALL open with a card in DIN A proportions that shows the name large. While the page scrolls, its words SHALL fly into the name at the top left, ending exactly on it. The card SHALL be skipped with reduced motion and SHALL NOT appear without JavaScript.

#### Scenario: Arrival from elsewhere
- **WHEN** a visitor opens the start page from another site or by typing the address
- **THEN** the card is shown, and scrolling moves its words into the name

#### Scenario: Back from a poster
- **WHEN** a visitor comes to the start page from another public page of the site
- **THEN** no card is shown

### Requirement: Text pages as a window
About, Beta, imprint and privacy SHALL each have their own address in both languages (`/de/ueber` and `/en/about`, `/de/beta` and `/en/beta`, `/de/impressum` and `/en/imprint`, `/de/datenschutz` and `/en/privacy`). With JavaScript, a link to Beta, imprint or privacy SHALL open its text as a window over the page, and closing the window SHALL leave the page where it was. About SHALL always open as a full page. 

#### Scenario: Open About
- **WHEN** a visitor on the grid picks About
- **THEN** the browser goes to the page `/de/ueber`, no window opens

#### Scenario: Imprint from the About page
- **WHEN** a visitor on `/de/ueber` picks Imprint at the end of the page
- **THEN** the imprint opens as a window, the address shows `/de/impressum`, and Escape or × closes it

#### Scenario: Open the address directly
- **WHEN** a visitor opens `/de/impressum` directly
- **THEN** they see the imprint as a page with a link back to the posters

### Requirement: Imprint beside the About text
The About page SHALL show the About text and beside it, below it on a phone, a short imprint: operator, typefaces, icons, data and code. The owner SHALL enter the operator once; the About page and the imprint page SHALL both show that entry.

#### Scenario: Short imprint
- **WHEN** the owner has entered the operator and a visitor opens `/de/ueber`
- **THEN** the page shows operator, typefaces, data and code, and no note or disclaimer in that column

### Requirement: About text in parts
The owner SHALL edit the About text in four fields for each language: About, note on corrections and removal, disclaimer, and greetings. The About page SHALL show them in this order. The imprint SHALL show the note and the disclaimer from the same fields. A field left empty SHALL show the approved text.

#### Scenario: Note and disclaimer in both places
- **WHEN** the owner changes the note or the disclaimer
- **THEN** the imprint and the About page both show the new text

#### Scenario: Greetings
- **WHEN** the owner changes the greetings
- **THEN** the About page shows them last, and the imprint does not show them

### Requirement: Imprint and privacy page
The site SHALL have an imprint and a privacy page in both languages, linked from every public page. The imprint SHALL consist of operator, note on corrections and removal, disclaimer and credits. The owner SHALL edit the texts in the private area. The owner's details SHALL NOT be stored in the public code.

#### Scenario: Change the address
- **WHEN** the owner changes the operator in the settings
- **THEN** the public imprint shows it without a new version of the app

### Requirement: Credit for the place data
The imprint page SHALL name the source and licence of the Kiez data in both languages, independent of the owner's own text.

#### Scenario: Owner changes the imprint
- **WHEN** the owner replaces the operator, note and disclaimer
- **THEN** the credit with source and licence link still stands on the imprint page

### Requirement: Launch switch
The public site SHALL have three states, set by the owner: hidden, beta and live. While it is hidden, only the signed-in owner SHALL see it; everyone else SHALL see the placeholder. In the beta, everyone with the address SHALL see it, every public page SHALL be marked as beta, and search engines SHALL be told not to index it. Live SHALL remove the mark and allow search engines. The app SHALL NOT change the state by itself.

#### Scenario: Before the beta
- **WHEN** someone who is not signed in opens any public page of the hidden site
- **THEN** they see the placeholder and no poster content

#### Scenario: Beta
- **WHEN** a visitor follows a link from a social network to a poster during the beta
- **THEN** they see the poster page with the beta mark, and the answer asks search engines not to index it

#### Scenario: Official start
- **WHEN** the owner switches from beta to live
- **THEN** the beta mark is gone, search engines may index the site, and all addresses stay the same

#### Scenario: Imprint missing
- **WHEN** the owner tries to switch to beta or live while the operator or a privacy text is empty
- **THEN** the app refuses and names what is missing

#### Scenario: Hide again
- **WHEN** the owner hides the site after the beta or the official start
- **THEN** visitors see the placeholder again and nothing is deleted
