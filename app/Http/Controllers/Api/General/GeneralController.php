<?php

namespace App\Http\Controllers\Api\General;

use App\Models\Page;
use App\Models\Feature;
use App\Filter\CityFilter;
use App\Models\FeatureValue;
use Illuminate\Http\Request;
use App\Filter\CountryFilter;
use App\Filter\CategoryFilter;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Faq\FaqResource;
use App\Http\Resources\Api\Dashboard\Admin\Setting\SettingResource;
use App\Models\{Brand, Category, City, Country, Setting,Faq,Slider};
use App\Http\Resources\Api\General\{PageResource, SimpleCountryResource, SimpleCityResource,SimpleSliderResource, SimpleBrandResource, SimpleCategoryResource,FeatureResource,FeatureValueResource,FeatureWithValueResource};

class GeneralController extends Controller
{
    public function countries(CountryFilter $filter)
    {
        $countries = Country::active()->filter($filter)->get();
        return json(SimpleCountryResource::collection($countries),trans('Sucess ✅'));
    }

    public function cities(CityFilter $filter)
    {
        $cities = City::active()->filter($filter)->get();
        return json(SimpleCityResource::collection($cities),trans('Sucess ✅'));
    }


    public function brands()
    {
        $brands = Brand::active()->with('media')->get();
        return json(SimpleBrandResource::collection($brands),trans('Sucess ✅'));
    }

    public function categories(CategoryFilter $filter)
    {
        $categories = Category::active()->with('media')->filter($filter)->get();
        return json(SimpleCategoryResource::collection($categories),trans('Sucess ✅'));
    }

    public function sliders()
    {
        $sliders = Slider::active()->with('media')->get();
        return json(SimpleSliderResource::collection($sliders),trans('Sucess ✅'));
    }

    public function setting(Request $request)
    {
        $settings = Setting::latest()->paginate(25);
        return json(SettingResource::collection($settings),trans('Sucess ✅'));
    }


    public function page()
    {
        $pages = Page::with('media')->get();
        return json(PageResource::collection($pages),trans('Sucess ✅'));
    }

    public function showPage($type)
    {
        $page = Page::where('type', $type)->first();
        return json(PageResource::make($page),trans('Sucess ✅'));
    }

    public function faqs()
    {
        $faqs = Faq::orderBy('ordering')->get();
        return json(FaqResource::collection($faqs),trans('Sucess ✅'));
    }


    public function features()
    {
        $features = Feature::get();
        return json(FeatureResource::collection($features),trans('Sucess ✅'));
    }

    
    public function feature($id)
    {
        $feature = Feature::where('id', $id)->first();
        return json(FeatureWithValueResource::make($feature),trans('Sucess ✅'));
    }

    public function values($id)
    {
        $values = FeatureValue::where('feature_id', $id)->get();
        return json(FeatureValueResource::collection($values),trans('Sucess ✅'));
    }


}
