# Contact Phone Numbers

A contact page is easier to use when every office's phone number is written the same way and visitors on a phone can tap it to call. You'll build a contact list that shows each number in a consistent international format with a call link, and shows a short message instead of a broken link for an office without a usable number.

You'll need Forest installed and access to your site's `templates` folder. The example writes the phone numbers into the template as ordinary strings, so you don't need a phone field, a section or any entries. Forest works with phone numbers stored as text and doesn't add a field of its own.

## How Forest Reads a Phone Number

A phone number written the way people dial it locally only makes sense once you know the country. `020 7031 3000` is a London number to someone in the UK, but the same digits mean nothing in Australia. You tell Forest the country with a region, which is a two-letter country code such as `GB` for the United Kingdom or `AU` for Australia.

When you don't give a region, Forest uses the country in your site's language, so an `en-AU` site reads local numbers as Australian and an `en-GB` site reads them as British. A language without a country, such as plain `en`, gives no default, and local numbers can't be read without a region.

A number that starts with `+` already includes its international calling code, such as `+1` for the United States and Canada, so it reads the same whatever the region.

Always keep phone numbers as strings. Storing them as numbers would lose the leading `0` and the `+`, and Forest needs both.

## Create the Contact List

Create a file called `templates/contact-phone-numbers.twig` and paste in this template:

```twig
{% set contacts = [
    {name: 'London office', number: '020 7031 3000 ext. 123', region: 'GB'},
    {name: 'California office', number: '+1 650 253 0000', region: null},
    {name: 'New office', number: 'not supplied', region: 'AU'}
] %}

<section>
    <h1>Contact Our Offices</h1>
    <ul>
        {% for contact in contacts %}
            {% set phone = phone_parse(contact.number, contact.region) %}

            <li>
                <strong>{{ contact.name }}</strong>:

                {% if phone and phone.valid %}
                    {{ phone_link(contact.number, contact.region, phone.international, {class: 'phone'}) }}
                {% else %}
                    Phone number unavailable
                {% endif %}
            </li>
        {% endfor %}
    </ul>
    <p>{{ phone_linkify('Main switchboard: +44 20 7031 3000') }}</p>
</section>
```

The `contacts` list holds three sample offices. The London number is written locally with an extension, so it has the region `GB` to make sure it's read as British on any site. The California number starts with `+1`, so its region is `null`, which leaves Forest to use the site's default. The new office has no real number yet.

For each office, the loop does two things:

- `phone_parse` reads the number and returns its details, or `null` when the text isn't a phone number at all. A number can be readable but still break its country's numbering rules, so the template checks both that `phone` exists and that `phone.valid` is true.
- `phone_link` builds the clickable link. Its label is `phone.international`, the number in international format, and it adds a `phone` class you can style. `phone_link` returns nothing for an invalid number, so the check above is mainly there to provide the formatted label and the fallback message.

The last paragraph uses `phone_linkify`, which finds phone numbers inside a sentence and links each one, leaving the rest of the text as it is.

## Check the Links in the Page Source

Craft serves a template in the `templates` folder at a URL matching its path, so visit `/contact-phone-numbers` on your site and view the page source. The list items should contain:

```html
<a href="tel:+44-20-7031-3000;ext=123" class="phone">+44 20 7031 3000 x123</a>
<a href="tel:+1-650-253-0000" class="phone">+1 650-253-0000</a>
Phone number unavailable
```

The London office shows its number in international format with extension 123, and its link address ends in `;ext=123`, so phones that support extensions can dial it. The California office shows `+1 650-253-0000`, which is how numbers in that region are written internationally. The new office shows “Phone number unavailable”. Below the list, the switchboard sentence reads “Main switchboard: +44 20 7031 3000” with the number linked.

Clicking a `tel:` link usually hands the number to a calling app, and what happens depends on the browser and operating system. Inspecting the link address is a reliable check even if your computer can't place calls.

To see why the region matters, change the London office's region from `'GB'` to `'AU'` and reload the page. Read as an Australian number, the digits don't fit Australia's numbering plan, so the London office now shows “Phone number unavailable”. Change it back to `'GB'` and the link returns.

## Keep the Output Safe

`phone_link` and `phone_linkify` return finished HTML with every label and attribute value escaped, so you don't need the `raw` filter, and you should keep Twig's autoescaping on. `phone_linkify` is designed for plain text. If its input contains HTML tags, it shows them as text rather than as markup, so don't pass rich-text field content to it. In authored HTML, use `phone_link` for each number instead.

A valid result means the number fits its country's numbering plan. That says nothing about whether anyone answers it, so confirming that a number belongs to a person takes a separate check, such as sending a code by text message.

## Load Offices From Entries

To list real offices, keep each number in a Plain Text field. This example assumes an Offices section with a Plain Text field with the handle `phone`, on a site whose language includes the offices' country, such as `en-AU`. Change the handles to match your site.

```twig
<ul>
    {% for office in craft.entries.section('offices').all() %}
        {% set phone = phone_parse(office.phone) %}

        <li>
            <strong>{{ office.title }}</strong>:

            {% if phone and phone.valid %}
                {{ phone_link(office.phone, label: phone.international, attributes: {class: 'phone'}) }}
            {% else %}
                Phone number unavailable
            {% endif %}
        </li>
    {% endfor %}
</ul>
```

There's no region argument, so Forest reads each number in the site's country. `label:` and `attributes:` are named arguments, which let `phone_link` skip its region argument and use the default. A site with offices in several countries can either ask editors to enter every number in international format starting with `+`, or store the region in its own field and pass it as the second argument. The [Phone Numbers](../template-guides/phone-numbers.md) guide explains dialling formats for callers in other countries.

If your page template starts with `{% extends %}`, put this code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks. Reload the page and check the link addresses in the source, as you did with the sample.

## Add a Location Label

If a place name would help visitors, add `phone_info(contact.number, 'description', contact.region)` inside the valid-number branch. For the London number, it returns `London`. The label comes from a table of how numbers were allocated, installed with Forest, so it describes where the number was issued rather than where the person answering is. Similar lookups return the original carrier or possible time zones. These tables load only when you call `phone_info`, so plain contact links stay fast.
