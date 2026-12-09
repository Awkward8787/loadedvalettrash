<?php

declare(strict_types=1);

namespace Lvt\Http\Controllers;

use Lvt\Audit;
use Lvt\Database;
use Lvt\HttpException;
use Lvt\Junk\Quote;
use Lvt\RateLimiter;
use Lvt\Request;
use Lvt\Response;
use Lvt\Session;
use Lvt\Settings;
use Lvt\Uploader;
use Lvt\View;

final class PublicController extends Controller
{
    public function home(): Response
    {
        return $this->page('public/home', 'Valet trash in ' . $this->areaName(), $this->defaultDescription(), [
            'documentTitle' => 'Valet Trash in ' . $this->areaName() . ' | Loaded Valet Trash',
            'reviews' => $this->approvedReviews(),
            'holidays' => $this->upcomingHolidays(),
            'faqs' => array_slice($this->faqs(), 0, 5),
            'jsonLd' => $this->jsonLd(),
        ]);
    }

    public function services(): Response
    {
        return $this->page(
            'public/services',
            'Services',
            'Doorstep valet trash for apartment complexes, party and event cleanup quoted per event, and junk pickup for furniture and move-out items. Serving apartment communities in ' . $this->areaName() . '.'
        );
    }

    public function how(): Response
    {
        return $this->page('public/how', 'How valet trash works', 'Monday, Wednesday, and Friday doorstep pickup for apartment communities in ' . $this->areaName() . '. Set-out window, bag rules, and what the leasing office does.', [
            'holidays' => $this->upcomingHolidays(),
        ]);
    }

    public function pricing(): Response
    {
        return $this->page('public/pricing', 'Pricing', 'Opt-in valet trash is ' . $this->priceWhole() . ' a month, billed by the leasing office. Community-wide service is quoted per property.', [
            'faqs' => $this->faqs(),
        ]);
    }

    public function who(): Response
    {
        return $this->page('public/who', 'Who we serve', 'Valet trash for apartments, property management companies, HOAs, student housing, senior living, and short-term rentals in ' . $this->areaName() . '.');
    }

    public function reviews(): Response
    {
        return $this->page('public/reviews', 'Reviews', 'Reviews from property managers and community staff. Loaded Valet Trash publishes a review only after it is approved.', [
            'reviews' => $this->approvedReviews(),
        ]);
    }

    public function reviewForm(): Response
    {
        return $this->page('public/review-form', 'Share a review', 'Submit a firsthand review of Loaded Valet Trash. It is published only after approval.');
    }

    public function reviewSubmit(): Response
    {
        $this->csrf();
        if ($trap = $this->honeypot('/reviews')) {
            return $trap;
        }
        $req = Request::current();
        $errors = [];
        $name = $req->string('reviewer_name');
        $property = $req->string('property_name');
        $role = $req->string('role_title');
        $rating = $req->int('rating', 0);
        $body = $req->string('body');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['reviewer_name'] = 'Enter your name.';
        }
        if (mb_strlen($property) < 2 || mb_strlen($property) > 180) {
            $errors['property_name'] = 'Enter the property name.';
        }
        if (mb_strlen($role) < 2 || mb_strlen($role) > 80) {
            $errors['role_title'] = 'Enter your role, such as community manager.';
        }
        if ($rating < 1 || $rating > 5) {
            $errors['rating'] = 'Choose a rating from 1 to 5.';
        }
        if (mb_strlen($body) < 20 || mb_strlen($body) > 2000) {
            $errors['body'] = 'Write at least a sentence (20 to 2,000 characters).';
        }
        if ($errors) {
            return $this->invalid('public/review-form', $errors, [
                'title' => 'Share a review',
                'description' => 'Submit a firsthand review.',
            ]);
        }
        $id = Database::insertRow('reviews', [
            'reviewer_name' => $name,
            'property_name' => $property,
            'role_title' => $role,
            'rating' => $rating,
            'body' => $body,
            'status' => 'pending',
            'created_at' => now_dt(),
            'moderated_by' => null,
            'moderated_at' => null,
        ]);
        Audit::write(null, 'review.submit', 'review', $id, 'Review submitted for moderation');
        Session::flash('success', 'Thank you. Your review is in the approval queue and will not appear on the site until it is approved.');
        return Response::redirect('/reviews');
    }

    public function faq(): Response
    {
        return $this->page('public/faq', 'FAQ', 'Answers for property managers about valet trash billing, bag rules, missed pickups, and the free 30-day trial in Valdosta. Serving apartment communities in ' . $this->areaName() . '.', [
            'faqs' => $this->faqs(),
        ]);
    }

    public function about(): Response
    {
        return $this->page('public/about', 'About', 'Loaded Valet Trash is owned by Anthony Jaamal Jones (Dondon) and serves apartment communities in ' . $this->areaName() . '.');
    }

    public function contact(): Response
    {
        $intent = Request::current()->string('intent');
        if ($intent === 'move_out' || $intent === 'junk_estimate') {
            return Response::redirect('/junk-pickup');
        }
        return $this->page('public/contact', 'Request a quote', 'Ask Loaded Valet Trash for a proposal, a walkthrough, or party and event cleanup. Send a message, or request a junk pickup estimate. Serving apartment communities in ' . $this->areaName() . '.');
    }

    public function contactSubmit(): Response
    {
        $this->csrf();
        if ($trap = $this->honeypot('/contact')) {
            return $trap;
        }
        $req = Request::current();
        $errors = [];
        $property = $req->string('property_name');
        $units = $req->int('units', 0);
        $contact = $req->string('contact_name');
        $email = $req->string('contact_email');
        $phone = $req->string('contact_phone');
        $message = $req->string('message');
        $kind = $req->string('kind', 'proposal');
        if ($kind === 'junk_estimate' || $kind === 'move_out') {
            return Response::redirect('/junk-pickup');
        }
        if (!array_key_exists($kind, inquiry_kinds())) {
            $kind = 'proposal';
        }
        if (mb_strlen($property) < 2 || mb_strlen($property) > 180) {
            $errors['property_name'] = 'Enter the property name.';
        }
        if ($units < 1 || $units > 5000) {
            $errors['units'] = 'Enter the number of units.';
        }
        if (mb_strlen($contact) < 2 || mb_strlen($contact) > 120) {
            $errors['contact_name'] = 'Enter a contact name.';
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['contact_email'] = 'Enter a valid email, or leave it blank and add a phone number.';
        }
        if ($email === '' && $phone === '') {
            $errors['contact_phone'] = 'Add an email or a phone number so we can reply.';
        }
        if (mb_strlen($phone) > 40) {
            $errors['contact_phone'] = 'That phone number is too long.';
        }
        if (mb_strlen($message) > 4000) {
            $errors['message'] = 'Keep the message under 4,000 characters.';
        }
        if ($errors) {
            return $this->invalid('public/contact', $errors, [
                'title' => 'Request a proposal',
                'description' => 'Ask for a walkthrough or a proposal.',
            ]);
        }
        $existing = Database::one('SELECT id FROM properties WHERE LOWER(name) = LOWER(?)', [$property]);
        if ($existing) {
            $propertyId = (int) $existing['id'];
            Database::insertRow('property_notes', [
                'property_id' => $propertyId,
                'user_id' => null,
                'body' => 'Website ' . inquiry_kind_label($kind) . ' request from ' . $contact . ($message !== '' ? ': ' . $message : '.'),
                'created_at' => now_dt(),
            ]);
        } else {
            $propertyId = Database::insertRow('properties', $this->newLead($property, $units));
            Database::insertRow('property_contacts', [
                'property_id' => $propertyId,
                'name' => $contact,
                'role_title' => 'Website inquiry',
                'phone' => blank_to_null($phone),
                'email' => blank_to_null($email),
                'is_primary' => 1,
                'created_at' => now_dt(),
            ]);
            if ($message !== '') {
                Database::insertRow('property_notes', [
                    'property_id' => $propertyId,
                    'user_id' => null,
                    'body' => $message,
                    'created_at' => now_dt(),
                ]);
            }
        }
        $inquiryId = Database::insertRow('inquiries', [
            'kind' => $kind,
            'property_name' => $property,
            'units_count' => $units,
            'contact_name' => $contact,
            'contact_email' => blank_to_null($email),
            'contact_phone' => blank_to_null($phone),
            'message' => blank_to_null($message),
            'status' => 'new',
            'property_id' => $propertyId,
            'created_at' => now_dt(),
        ]);
        Audit::write(null, 'inquiry.create', 'inquiry', $inquiryId, 'Public ' . $kind . ' form');
        Session::flash('success', 'Thank you. We have your request and will follow up using the contact details you sent.');
        return Response::redirect('/contact');
    }

    public function inquirySubmit(): Response
    {
        $this->csrf();
        if ($trap = $this->honeypot('/contact')) {
            return $trap;
        }
        $req = Request::current();
        if ($req->string('inq_need') === 'junk_estimate') {
            return Response::redirect('/junk-pickup');
        }
        $errors = [];
        $name = $req->string('inq_name');
        $email = $req->string('inq_email');
        $phone = $req->string('inq_phone');
        $role = $req->string('inq_role');
        $organization = $req->string('inq_organization');
        $area = $req->string('inq_service_area');
        $need = $req->string('inq_need');
        $message = $req->string('inq_message');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['inq_name'] = 'Enter your name.';
        }
        if ($email === '' || mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['inq_email'] = 'Enter a valid email.';
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if ($phone !== '' && (!is_string($digits) || strlen($digits) < 7 || strlen($digits) > 15 || mb_strlen($phone) > 40)) {
            $errors['inq_phone'] = 'Enter a phone number, or leave it blank.';
        }
        if (!array_key_exists($role, outreach_roles())) {
            $errors['inq_role'] = 'Choose a role.';
        }
        if (mb_strlen($organization) > 180) {
            $errors['inq_organization'] = 'Keep the property or company name under 180 characters.';
        }
        if (!array_key_exists($area, service_area_options())) {
            $errors['inq_service_area'] = 'Choose a service area.';
        }
        if (!array_key_exists($need, outreach_needs())) {
            $errors['inq_need'] = 'Choose what you need.';
        }
        if (mb_strlen($message) < 2 || mb_strlen($message) > 4000) {
            $errors['inq_message'] = 'Enter a message (up to 4,000 characters).';
        }
        $view = [
            'title' => 'Request a quote',
            'description' => 'Ask Loaded Valet Trash for a proposal or send a message.',
        ];
        if ($errors) {
            return $this->invalid('public/contact', $errors, $view);
        }
        if (RateLimiter::tooManyContactInquiries($req->ip())) {
            return $this->invalid('public/contact', [
                'form' => 'Too many messages from this connection. Wait a few minutes and try again.',
            ], $view);
        }
        $id = Database::insertRow('contact_inquiries', [
            'name' => $name,
            'email' => $email,
            'phone' => blank_to_null($phone),
            'role' => $role,
            'organization' => blank_to_null($organization),
            'service_area' => $area,
            'need' => $need,
            'message' => $message,
            'status' => 'new',
            'notes' => null,
            'ip' => $req->ip(),
            'created_at' => now_dt(),
        ]);
        Audit::write(null, 'outreach.create', 'contact_inquiry', $id, 'Public contact form');
        Session::flash('success', 'Thank you. We have your message and will follow up using the contact details you sent.');
        return Response::redirect('/contact#inquiry');
    }

    public function junk(): Response
    {
        return $this->page('public/junk', 'Junk pickup', $this->junkDescription(), $this->junkExtra());
    }

    public function junkSubmit(): Response
    {
        $this->csrf();
        if ($trap = $this->honeypot('/junk-pickup')) {
            return $trap;
        }
        $req = Request::current();
        $errors = [];
        $name = $req->string('name');
        $email = $req->string('email');
        $phone = $req->string('phone');
        $address = $req->string('address');
        $area = $req->string('service_area');
        $when = $req->string('preferred_on');
        $mode = $req->string('mode', 'items');
        $load = $req->string('load_size');
        $note = $req->string('note');
        $qty = [];
        foreach (Quote::items() as $code => $label) {
            $qty[$code] = $req->int('qty_' . $code, 0);
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['name'] = 'Enter your name.';
        }
        if ($email === '' || mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email.';
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if ($phone !== '' && (!is_string($digits) || strlen($digits) < 7 || strlen($digits) > 15 || mb_strlen($phone) > 40)) {
            $errors['phone'] = 'Enter a phone number, or leave it blank.';
        }
        if (mb_strlen($address) < 2 || mb_strlen($address) > 255) {
            $errors['address'] = 'Enter the address or city.';
        }
        if (!array_key_exists($area, service_area_options())) {
            $errors['service_area'] = 'Choose a service area.';
        }
        if (!valid_date($when) || $when < today_date()) {
            $errors['preferred_on'] = 'Choose today or a later date.';
        }
        if ($mode !== 'items' && $mode !== 'load') {
            $errors['mode'] = 'Choose item counts or a load size.';
        } elseif ($mode === 'load') {
            if (!array_key_exists($load, Quote::loads())) {
                $errors['load_size'] = 'Choose a load size.';
            }
        } else {
            $chosen = false;
            foreach (Quote::items() as $code => $label) {
                $n = $qty[$code];
                if ($n < 0 || $n > 50) {
                    $errors['qty_' . $code] = 'Enter a quantity from 0 to 50.';
                } elseif ($n > 0) {
                    $chosen = true;
                }
            }
            if (!$chosen && !isset($errors['qty_couch'])) {
                $errors['mode'] = 'Enter at least one item.';
            }
        }
        if (mb_strlen($note) > 4000) {
            $errors['note'] = 'Keep the note under 4,000 characters.';
        }
        if ($errors) {
            return $this->invalid('public/junk', $errors, $this->junkPageData());
        }
        if (RateLimiter::tooManyJunkEstimates($req->ip())) {
            return $this->invalid('public/junk', [
                'form' => 'Too many estimates from this connection. Wait a few minutes and try again.',
            ], $this->junkPageData());
        }
        $photo = null;
        $file = $req->file('photo');
        if ($file) {
            try {
                $photo = Uploader::storeImage($file);
            } catch (HttpException $e) {
                return $this->invalid('public/junk', ['photo' => $e->getMessage()], $this->junkPageData());
            }
        }
        $book = Quote::book(Database::one('SELECT * FROM junk_rates WHERE id = 1'));
        $quote = $mode === 'load'
            ? Quote::total('load', [], $load, $book)
            : Quote::total('items', $qty, null, $book);
        $lines = [];
        if ($mode === 'items') {
            foreach (Quote::items() as $code => $label) {
                if ($qty[$code] > 0) {
                    $lines[] = ['code' => $code, 'qty' => $qty[$code]];
                }
            }
        }
        $id = Database::insertRow('junk_estimates', [
            'name' => $name,
            'email' => $email,
            'phone' => blank_to_null($phone),
            'address' => $address,
            'service_area' => $area,
            'preferred_on' => $when,
            'mode' => $mode,
            'load_size' => $mode === 'load' ? $load : null,
            'items_json' => $mode === 'items' ? json_encode($lines, JSON_UNESCAPED_SLASHES) : null,
            'note' => blank_to_null($note),
            'estimate_low_cents' => $quote === null ? null : $quote['low'],
            'estimate_high_cents' => $quote === null ? null : $quote['high'],
            'photo_path' => $photo,
            'status' => 'new',
            'notes' => null,
            'ip' => $req->ip(),
            'created_at' => now_dt(),
        ]);
        Audit::write(null, 'junk_estimate.create', 'junk_estimate', $id, 'Public junk pickup form');
        $thanks = 'Thank you. We have your junk pickup request. ';
        $thanks .= $quote === null ? Quote::FOLLOW_UP : Quote::ESTIMATE_LABEL . ' ' . Quote::moneyRange($quote) . '.';
        Session::flash('success', $thanks);
        return Response::redirect('/junk-pickup');
    }

    public function careers(): Response
    {
        $data = $this->careersView();
        return $this->page('public/careers', $data['title'], $data['description'], [
            'setout' => $data['setout'],
            'pickup' => $data['pickup'],
        ]);
    }

    public function careersSubmit(): Response
    {
        $this->csrf();
        if ($trap = $this->honeypot('/careers')) {
            return $trap;
        }
        $req = Request::current();
        $errors = [];
        $role = $req->string('role');
        $name = $req->string('full_name');
        $phone = $req->string('phone');
        $email = $req->string('email');
        $city = $req->string('city');
        $experience = $req->string('experience');
        $start = $req->string('start_date');
        $heard = $req->string('heard_about');
        $digits = preg_replace('/\D+/', '', $phone);
        $isAdult = $this->yesNo($req->string('is_18'), 'is_18', 'Say whether you are 18 or older.', $errors);
        $transport = $this->yesNo($req->string('has_transportation'), 'has_transportation', 'Say whether you have reliable transportation.', $errors);
        $canLift = $this->yesNo($req->string('can_lift'), 'can_lift', 'Say whether you can lift about 40 lb.', $errors);
        $days = $this->chosenDays($req->post['days'] ?? []);
        if (!array_key_exists($role, job_roles())) {
            $errors['role'] = 'Choose a role.';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['full_name'] = 'Enter your full name.';
        }
        if (!is_string($digits) || strlen($digits) < 7 || strlen($digits) > 15 || mb_strlen($phone) > 40) {
            $errors['phone'] = 'Enter a phone number.';
        }
        if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
            $errors['email'] = 'Enter a valid email, or leave it blank.';
        }
        if (mb_strlen($city) < 2 || mb_strlen($city) > 120) {
            $errors['city'] = 'Enter your city.';
        }
        if ($days === []) {
            $errors['days'] = 'Choose at least one evening, Monday through Friday.';
        }
        if (mb_strlen($experience) > 4000) {
            $errors['experience'] = 'Keep experience under 4,000 characters.';
        }
        if (!valid_date($start)) {
            $errors['start_date'] = 'Enter the date you can start.';
        }
        if (mb_strlen($heard) < 2 || mb_strlen($heard) > 190) {
            $errors['heard_about'] = 'Tell us how you heard about us.';
        }
        if ($req->string('consent') !== '1') {
            $errors['consent'] = 'Confirm we can contact you about this application.';
        }
        if ($errors) {
            return $this->invalid('public/careers', $errors, $this->careersView());
        }
        if (RateLimiter::tooManyApplications($req->ip())) {
            return $this->invalid('public/careers', [
                'form' => 'Too many applications from this connection. Wait a few minutes and try again.',
            ], $this->careersView());
        }
        $id = Database::insertRow('job_applications', [
            'role' => $role,
            'full_name' => $name,
            'phone' => $phone,
            'email' => blank_to_null($email),
            'city' => $city,
            'is_adult' => $isAdult,
            'has_transportation' => $transport,
            'days_available' => implode(',', $days),
            'can_lift' => $canLift,
            'experience' => blank_to_null($experience),
            'start_date' => $start,
            'heard_about' => $heard,
            'consent' => 1,
            'status' => 'new',
            'notes' => null,
            'ip' => $req->ip(),
            'created_at' => now_dt(),
        ]);
        Audit::write(null, 'application.create', 'job_application', $id, 'Public careers form');
        Session::flash('success', 'Thank you. We have your application.');
        return Response::redirect('/careers');
    }

    public function missed(): Response
    {
        return $this->page('public/missed', 'Report a missed pickup', 'Residents and leasing offices can report a missed valet trash pickup. If the bag was out by the end of the set-out window, we schedule a return the same day.');
    }

    public function missedSubmit(): Response
    {
        $this->csrf();
        if ($trap = $this->honeypot('/missed-pickup')) {
            return $trap;
        }
        $req = Request::current();
        $errors = [];
        $property = $req->string('property_name');
        $unit = $req->string('unit_label');
        $name = $req->string('reporter_name');
        $contact = $req->string('reporter_contact');
        $description = $req->string('description');
        $when = $req->string('happened_on');
        if (mb_strlen($property) < 2) {
            $errors['property_name'] = 'Enter the property name.';
        }
        if ($unit === '' || mb_strlen($unit) > 40) {
            $errors['unit_label'] = 'Enter the unit number.';
        }
        if (mb_strlen($name) < 2) {
            $errors['reporter_name'] = 'Enter your name.';
        }
        if ($contact === '' || mb_strlen($contact) > 190) {
            $errors['reporter_contact'] = 'Enter a phone number or email.';
        }
        if (mb_strlen($description) < 10) {
            $errors['description'] = 'Tell us what was set out and when.';
        }
        if ($when !== '' && !valid_date($when)) {
            $errors['happened_on'] = 'Use a real date.';
        }
        if ($errors) {
            return $this->invalid('public/missed', $errors, [
                'title' => 'Report a missed pickup',
                'description' => 'Report a missed valet trash pickup.',
            ]);
        }
        $match = Database::one('SELECT id FROM properties WHERE LOWER(name) = LOWER(?)', [$property]);
        $note = $description;
        if ($when !== '') {
            $note = 'Service night ' . $when . '. ' . $note;
        }
        $id = Database::insertRow('issues', [
            'property_id' => $match ? (int) $match['id'] : null,
            'resident_id' => null,
            'route_stop_id' => null,
            'unit_label' => $unit,
            'external_property_name' => $property,
            'type' => 'missed_pickup',
            'violation_kind' => null,
            'source' => 'public',
            'status' => 'open',
            'reporter_name' => $name,
            'reporter_contact' => $contact,
            'reporter_role' => $req->string('reporter_role') !== '' ? $req->string('reporter_role') : 'Resident or office',
            'description' => $note,
            'photo_path' => null,
            'created_by' => null,
            'created_at' => now_dt(),
            'resolved_at' => null,
        ]);
        Audit::write(null, 'issue.public_miss', 'issue', $id, 'Missed pickup reported from the website');
        Session::flash('success', 'We logged the missed pickup. If the bag was out on time, the return is the same day.');
        return Response::redirect('/missed-pickup');
    }

    public function privacy(): Response
    {
        return $this->page('public/privacy', 'Privacy policy', 'How Loaded Valet Trash handles information collected on this website and while running doorstep pickup.');
    }

    public function terms(): Response
    {
        return $this->page('public/terms', 'Terms', 'Service terms for Loaded Valet Trash doorstep pickup in ' . $this->areaName() . '.');
    }

    public function sitemap(): Response
    {
        $paths = ['/', '/services', '/how-it-works', '/pricing', '/who-we-serve', '/reviews', '/reviews/new', '/faq', '/about', '/contact', '/junk-pickup', '/careers', '/missed-pickup', '/privacy', '/terms'];
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($paths as $path) {
            $xml .= '<url><loc>' . e(base_url($path === '/' ? '/' : ltrim($path, '/'))) . '</loc></url>';
        }
        $xml .= '</urlset>';
        return Response::text($xml, 200, 'application/xml; charset=utf-8');
    }

    public function robots(): Response
    {
        $body = "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /login\nDisallow: /account\nSitemap: " . base_url('sitemap.xml') . "\n";
        return Response::text($body);
    }

    public function manifest(): Response
    {
        $json = json_encode([
            'name' => 'Loaded Valet Trash',
            'short_name' => 'Loaded',
            'start_url' => '/admin/tonight',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#000000',
            'icons' => [
                ['src' => '/assets/brand/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
                ['src' => '/assets/brand/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
            ],
        ], JSON_UNESCAPED_SLASHES);
        return Response::text((string) $json, 200, 'application/manifest+json');
    }

    private function junkDescription(): string
    {
        return 'Junk pickup for apartment communities and residents in ' . $this->areaName() . ', including furniture and move-out items. Request an estimate.';
    }

    /** @return array<string,mixed> */
    private function junkExtra(): array
    {
        $row = Database::one('SELECT * FROM junk_rates WHERE id = 1');
        $name = (string) (Settings::get()['business_name'] ?? 'Loaded Valet Trash');
        return [
            'rateBook' => Quote::book($row),
            'jsonLd' => [
                '@context' => 'https://schema.org',
                '@type' => 'Service',
                'name' => 'Junk pickup',
                'serviceType' => 'Junk pickup',
                'provider' => [
                    '@type' => 'ProfessionalService',
                    'name' => $name,
                    'url' => base_url('/'),
                ],
                'areaServed' => ['Valdosta', 'Lowndes County', 'Atlanta, GA', 'Tampa, FL'],
                'description' => 'Bulk and junk item removal for apartment communities and residents, including furniture and move-out items.',
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function junkPageData(): array
    {
        return array_merge([
            'title' => 'Junk pickup',
            'description' => $this->junkDescription(),
        ], $this->junkExtra());
    }

    /** @return list<array<string,mixed>> */
    private function approvedReviews(): array
    {
        return Database::all('SELECT reviewer_name, property_name, role_title, rating, body, created_at FROM reviews WHERE status = "approved" ORDER BY created_at DESC LIMIT 24');
    }

    /** @return list<array<string,mixed>> */
    private function upcomingHolidays(): array
    {
        return Database::all('SELECT name, observed_on, service_off, instructions FROM holidays WHERE observed_on >= ? ORDER BY observed_on ASC', [today_date()]);
    }

    /** @return list<array{q:string,a:string}> */
    private function faqs(): array
    {
        $s = Settings::get();
        $price = money_plain((int) $s['opt_in_price_cents']);
        $bags = (int) $s['max_bags_per_night'];
        $holidayBags = (int) $s['holiday_bags'];
        $weight = (int) $s['max_bag_weight_lb'];
        $setout = clock_range((string) $s['setout_start'], (string) $s['setout_end']);
        $pickup = clock_range((string) $s['pickup_start'], (string) $s['pickup_end']);
        $report = (string) $s['missed_report_by'];
        $share = rtrim(rtrim(number_format((float) $s['default_property_share_percent'], 2), '0'), '.');
        $items = [
            [
                'q' => 'What does the property pay?',
                'a' => 'Under the opt-in model, there is no separate vendor bill. Residents who want the service pay ' . $price . ' a month through rent. If we agree on a property share, the office keeps that percentage and remits the rest. The share we use as a starting point is ' . $share . '%. Community-wide service is a separate quote.',
            ],
            [
                'q' => 'How does billing work?',
                'a' => 'The resident signs a one-page opt-in addendum. The office adds ' . $price . ' to the ledger, the same way it bills pet rent or a parking fee. On the 1st we send the active roster. The property remits by the 10th. A resident can cancel with 30 days’ written notice to the office, ending at the next month-end. New residents can opt in any time. Billing is not prorated for the holiday nights built into the price.',
            ],
            [
                'q' => 'What do residents do?',
                'a' => 'On Monday, Wednesday, and Friday, tie the trash in a bag and put it inside your can. Put your trash can outside your door with the bagged trash inside it during ' . $setout . '. Never put a loose bag on the ground. A second bag goes on top of the can, never on the ground or beside it. On extra-bag nights, extra bags go only on top of the can, never on the ground or beside it. Not on stairs or walkways. Porters collect from ' . $pickup . ' and take the trash to the property compactor or dumpster. Cans left out before the window, or still out after pickup, go back inside. Loose bags scatter garbage.',
            ],
            [
                'q' => 'What are the bag rules?',
                'a' => 'Tie the trash in a bag and put it inside your can. Tied, leak-proof bags, kitchen size (13 gallon) up to 30 gallon, ' . $weight . ' pounds max, up to ' . $bags . ' bags a night (' . $holidayBags . ' the night after a holiday). On extra-bag nights, extra bags go only on top of the can, never on the ground or beside it. Put your trash can outside your door with the bagged trash inside it. Never put a loose bag on the ground. Set the can right outside your door during the set-out window, not on stairs or walkways. A second bag goes on top of the can, never on the ground or beside it. Loose bags scatter garbage. No loose trash, no open boxes, no leaking bags. Flatten and tie cardboard into a small bundle of up to 2 boxes, or take it to the compactor. We do not take furniture, mattresses, electronics, paint, chemicals, batteries, needles or medical waste, construction debris, hot ashes, or unbagged pet waste.',
            ],
            [
                'q' => 'Do you clean up after events or pick up junk?',
                'a' => 'Yes. Party and event cleanup is for residents, properties and clubhouses, and private events. Pricing is quoted per event. Junk pickup is bulk item removal for apartment communities and residents, including furniture and move-out items. There is no published junk pickup price. Use the junk pickup form to request an estimate.',
            ],
            [
                'q' => 'What if a pickup is missed?',
                'a' => 'If the can was out by the end of the set-out window, with the bagged trash inside it, and it was not collected, tell the leasing office by ' . $report . ' the next day (or use the missed-pickup form on this site). If it was our miss, we come back the same day. If the can went out late, it waits for the next service night.',
            ],
            [
                'q' => 'Will trash at the door cause pests or odor?',
                'a' => 'The can is outside only during the set-out window and is collected the same night, so trash is not left overnight on a normal route. Tie the trash in a bag and put it inside the can. A second bag goes on top of the can, never on the ground or beside it. On extra-bag nights, extra bags go only on top of the can, never on the ground or beside it. Never put a loose bag on the ground. Loose bags scatter garbage. A rule break gets a door notice and a photo for the office. Porters carry absorbent and a broom for drips they cause.',
            ],
            [
                'q' => 'How much work is this for my staff?',
                'a' => 'The office adds the rent line and sends one monthly remittance from the roster we provide. We handle questions about the pickup itself. Lease enforcement, including any fee your community already uses for rule breaks, stays with the property.',
            ],
            [
                'q' => 'Can we try it first?',
                'a' => 'Yes. The offer includes a free 30-day trial on the buildings you choose. We provide flyers and a simple opt-in addendum. At day 30 you continue, expand, or stop.',
            ],
            [
                'q' => 'Which nights do you run?',
                'a' => 'Monday, Wednesday, and Friday, including Friday night, so the can can go out before the weekend. We do not run Saturday or Sunday. Listed holidays are off, with notice ahead of time, and the next service night allows up to ' . $holidayBags . ' bags. Severe storms, lightning, or a tropical-storm warning can delay a route up to two hours or cancel it. Residents are told by 7 PM, and the next night is a double-bag night. On those extra-bag nights, extra bags go only on top of the can, never on the ground or beside it.',
            ],
        ];
        $items[] = [
            'q' => 'Do porters go inside apartments?',
            'a' => 'No. Porters pick up the can outside the door, with the bagged trash inside it, and a second bag only if it is on top of the can. They take that trash to the property compactor or dumpster. A certificate is provided before service starts. This website does not state a policy limit and does not name a property as an additional insured.',
        ];
        if (filled($s['insurance_text'] ?? null)) {
            $items[] = [
                'q' => 'Where is the certificate described?',
                'a' => 'A certificate is provided before service starts. ' . trim((string) $s['insurance_text']),
            ];
        }
        $area = trim((string) ($s['service_area'] ?? ''));
        if ($area !== '') {
            $items[] = [
                'q' => 'Where do you serve?',
                'a' => 'We are set up for ' . $area . '. If your community is nearby and not on that list, ask anyway and we will tell you honestly whether we can reach it on a weeknight route.',
            ];
        }
        return $items;
    }

    /** @return array{title:string,description:string,setout:string,pickup:string} */
    private function careersView(): array
    {
        $s = Settings::get();
        return [
            'title' => 'Careers',
            'description' => 'Laborer starts at $18 an hour. Supervisor starts at $20 an hour. Monday, Wednesday, and Friday evening routes in Valdosta / Lowndes County.',
            'setout' => clock_range((string) $s['setout_start'], (string) $s['setout_end']),
            'pickup' => clock_range((string) $s['pickup_start'], (string) $s['pickup_end']),
        ];
    }

    /** @param array<string,string> $errors */
    private function yesNo(string $value, string $key, string $message, array &$errors): ?int
    {
        if ($value !== 'yes' && $value !== 'no') {
            $errors[$key] = $message;
            return null;
        }
        return $value === 'yes' ? 1 : 0;
    }

    /** @param mixed $raw */
    private function chosenDays(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $picked = [];
        foreach ($raw as $day) {
            if (is_string($day) && array_key_exists($day, job_days())) {
                $picked[$day] = true;
            }
        }
        $days = [];
        foreach (array_keys(job_days()) as $day) {
            if (isset($picked[$day])) {
                $days[] = $day;
            }
        }
        return $days;
    }

    private function page(string $template, string $title, string $description, array $extra = []): Response
    {
        return View::page($template, array_merge([
            'title' => $title,
            'description' => $description,
        ], $this->withPageSchema($title, $extra)));
    }

    /**
     * BreadcrumbList on inner pages. FAQPage only on /faq, where the answers are in the HTML.
     *
     * @param array<string,mixed> $extra
     * @return array<string,mixed>
     */
    private function withPageSchema(string $title, array $extra): array
    {
        $path = Request::current()->path;
        if ($path === '/' || $path === '') {
            return $extra;
        }
        $blocks = [];
        if (isset($extra['jsonLd']) && is_array($extra['jsonLd'])) {
            $existing = $extra['jsonLd'];
            if (isset($existing['@type'])) {
                $blocks[] = $existing;
            } else {
                foreach ($existing as $block) {
                    if (is_array($block)) {
                        $blocks[] = $block;
                    }
                }
            }
        }
        $blocks[] = [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                [
                    '@type' => 'ListItem',
                    'position' => 1,
                    'name' => 'Home',
                    'item' => base_url('/'),
                ],
                [
                    '@type' => 'ListItem',
                    'position' => 2,
                    'name' => $title,
                    'item' => base_url(ltrim($path, '/')),
                ],
            ],
        ];
        if ($path === '/faq' && isset($extra['faqs']) && is_array($extra['faqs'])) {
            $entities = [];
            foreach ($extra['faqs'] as $faq) {
                if (!is_array($faq) || !isset($faq['q'], $faq['a'])) {
                    continue;
                }
                $question = trim((string) $faq['q']);
                $answer = trim((string) $faq['a']);
                if ($question === '' || $answer === '') {
                    continue;
                }
                $entities[] = [
                    '@type' => 'Question',
                    'name' => $question,
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => $answer,
                    ],
                ];
            }
            if ($entities !== []) {
                $blocks[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'FAQPage',
                    'mainEntity' => $entities,
                ];
            }
        }
        $extra['jsonLd'] = count($blocks) === 1 ? $blocks[0] : $blocks;
        return $extra;
    }

    private function defaultDescription(): string
    {
        $price = $this->priceWhole();
        return 'Serving apartment communities in ' . $this->areaName() . '. Residents opt in for ' . $price . ' a month. Monday, Wednesday, and Friday evening pickup. Request a proposal.';
    }

    private function areaName(): string
    {
        $area = trim((string) (Settings::get()['service_area'] ?? ''));
        return $area !== '' ? $area : service_area_phrase();
    }

    private function priceWhole(): string
    {
        return money_plain((int) Settings::get()['opt_in_price_cents']);
    }

    /** @return array<string,mixed> */
    private function newLead(string $name, int $units): array
    {
        $now = now_dt();
        return [
            'management_company_id' => null,
            'name' => $name,
            'address' => null,
            'city' => null,
            'state' => 'GA',
            'postal_code' => null,
            'units_count' => $units,
            'planned_doors' => null,
            'website' => null,
            'has_valet_trash' => 'unknown',
            'stage' => 'lead',
            'lost_reason' => null,
            'pricing_model' => 'opt_in',
            'opt_in_price_cents' => null,
            'property_share_percent' => null,
            'per_door_rate_cents' => null,
            'flat_rate_cents' => null,
            'service_days' => 'mon,tue,wed,thu,fri',
            'setout_start' => null,
            'setout_end' => null,
            'pickup_start' => null,
            'pickup_end' => null,
            'minutes_per_door' => null,
            'minutes_fixed' => null,
            'compactor_location' => null,
            'gate_access_notes' => null,
            'contract_start' => null,
            'contract_end' => null,
            'trial_start' => null,
            'trial_end' => null,
            'follow_up_on' => null,
            'supplies_cents' => null,
            'gas_cents' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** @return array<string,mixed> */
    private function jsonLd(): array
    {
        $s = Settings::get();
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'ProfessionalService',
            'name' => (string) $s['business_name'],
            'url' => base_url('/'),
            'image' => base_url('assets/brand/og-share.jpg'),
            'description' => $this->defaultDescription(),
            'founder' => [
                '@type' => 'Person',
                'name' => 'Anthony Jaamal Jones',
            ],
            'areaServed' => ['Valdosta', 'Lowndes County', 'Atlanta, GA', 'Tampa, FL'],
            'hasOfferCatalog' => [
                '@type' => 'OfferCatalog',
                'name' => 'Services',
                'itemListElement' => [
                    ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Doorstep valet trash']],
                    ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Party and event cleanup']],
                    ['@type' => 'Offer', 'itemOffered' => ['@type' => 'Service', 'name' => 'Junk pickup']],
                ],
            ],
        ];
        if (filled($s['phone'] ?? null)) {
            $data['telephone'] = (string) $s['phone'];
        }
        if (filled($s['email'] ?? null)) {
            $data['email'] = (string) $s['email'];
        }
        if (filled($s['address'] ?? null)) {
            $data['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => (string) $s['address'],
                'addressRegion' => 'GA',
                'addressCountry' => 'US',
            ];
        }
        return $data;
    }
}
